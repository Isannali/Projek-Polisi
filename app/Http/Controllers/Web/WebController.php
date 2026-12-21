<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Enums\LevelIsu;
use App\Enums\StatusTiket;
use App\Enums\StatusVerifikasi;
use App\Jobs\BuatSaranDisposisi;
use App\Http\Controllers\Controller;
use App\Models\KataKunci;
use App\Models\HasilCek;
use App\Models\Isu;
use App\Models\Mention;
use App\Models\Pengguna;
use App\Models\SumberKonten;
use App\Models\Tiket;
use App\Models\TiketBukti;
use App\Models\Satuan;
use App\Services\Ingesti\KlasifikasiAi;
use App\Services\Ingesti\PengaturanAi;
use App\Services\Akun\AkunService;
use App\Services\Akun\AkunTerkunciException;
use App\Services\Topik\FeedTopik;
use App\Models\KodeVerifikasi;
use App\Services\Isu\IsuService;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpService;
use App\Services\Otp\OtpTerlaluSeringException;
use App\Services\Otp\OtpTidakTersediaException;
use App\Support\Rentang;
use App\Services\Tiket\DisposisiService;
use App\Services\Tiket\PoinRespons;
use App\Services\Tiket\SaranDisposisi;
use App\Services\Tiket\TiketService;
use App\Services\Wilayah\CakupanTiket;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Halaman web Command Center. Memakai layanan yang sama dengan API, jadi aturan cakupan dan
 * peran berlaku di sini juga.
 */
class WebController extends Controller
{

    public function __construct(
        private readonly CakupanTiket $cakupan,
        private readonly TiketService $tiket,
        private readonly IsuService $isu,
        private readonly AkunService $akun,
        private readonly OtpService $otp,
    ) {}

    public function beranda()
    {
        return redirect(Auth::check() ? Auth::user()->halamanAwal() : '/masuk');
    }

    public function masukForm()
    {
        return view('masuk');
    }

    public function masuk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        try {
            $pengguna = $this->akun->masuk($data['login'], $data['password']);
        } catch (AkunTerkunciException $e) {
            throw ValidationException::withMessages(['login' => 'Akun terkunci sementara. Coba lagi setelah '.$e->sampai->timezone('Asia/Jakarta')->format('H:i').' WIB.']);
        }

        if (config('otp.wajib')) {
            try {
                $otp = $this->otp->buat($pengguna);
            } catch (OtpTerlaluSeringException $e) {
                throw ValidationException::withMessages(['login' => 'Kode verifikasi sudah diminta berulang kali. Coba lagi setelah '.$e->sampai->timezone('Asia/Jakarta')->format('H:i').' WIB.']);
            } catch (OtpTidakTersediaException $e) {
                throw ValidationException::withMessages(['login' => $e->getMessage()]);
            }

            // Belum masuk: hanya id tantangan yang disimpan di sesi sampai kode benar.
            $request->session()->regenerate();
            $request->session()->put('otp_kode_id', $otp->id);

            return redirect('/masuk/verifikasi');
        }

        Auth::login($pengguna);
        $request->session()->regenerate();
        $request->session()->forget('penugasan_aktif');

        if ($pengguna->harus_ganti_sandi) {
            return redirect('/ganti-kata-sandi');
        }

        // Tautan yang dibuka sebelum masuk (misalnya link tiket dari rekap Excel) dibuka lagi setelah masuk; /peran meneruskannya sendiri.
        return $pengguna->penugasanAktif()->count() > 1 ? redirect('/peran') : $this->tujuanSetelahMasuk($request);
    }

    public function verifikasiForm(Request $request)
    {
        return $this->kodeMenunggu($request) ? view('masuk-verifikasi') : redirect('/masuk');
    }

    public function verifikasi(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'regex:/^\d{6}$/'],
        ], [
            'kode.regex' => 'Kode verifikasi terdiri dari 6 angka.',
            'kode.required' => 'Masukkan kode verifikasi.',
        ]);

        $tantangan = $this->kodeMenunggu($request);
        if (! $tantangan) {
            return redirect('/masuk');
        }

        try {
            $pengguna = $this->akun->verifikasiOtp($tantangan->tantangan, $data['kode']);
        } catch (OtpException $e) {
            throw ValidationException::withMessages(['kode' => $e->getMessage()]);
        }

        Auth::login($pengguna);
        $request->session()->regenerate();
        $request->session()->forget(['otp_kode_id', 'penugasan_aktif']);

        if ($pengguna->harus_ganti_sandi) {
            return redirect('/ganti-kata-sandi');
        }

        // Tautan yang dibuka sebelum masuk (misalnya link tiket dari rekap Excel) dibuka lagi setelah masuk; /peran meneruskannya sendiri.
        return $pengguna->penugasanAktif()->count() > 1 ? redirect('/peran') : $this->tujuanSetelahMasuk($request);
    }

    public function kirimUlangOtp(Request $request): RedirectResponse
    {
        $tantangan = $this->kodeMenunggu($request);
        if (! $tantangan) {
            return redirect('/masuk');
        }

        try {
            $baru = $this->otp->buat($tantangan->pengguna);
        } catch (OtpTerlaluSeringException $e) {
            throw ValidationException::withMessages(['kode' => 'Kode baru sudah diminta berulang kali. Coba lagi setelah '.$e->sampai->timezone('Asia/Jakarta')->format('H:i').' WIB.']);
        } catch (OtpTidakTersediaException $e) {
            throw ValidationException::withMessages(['kode' => $e->getMessage()]);
        }

        $request->session()->put('otp_kode_id', $baru->id);

        return redirect('/masuk/verifikasi')->with('status', 'Kode verifikasi baru sudah dikirim.');
    }

    private function kodeMenunggu(Request $request): ?KodeVerifikasi
    {
        $id = $request->session()->get('otp_kode_id');

        return $id ? KodeVerifikasi::with('pengguna')->find($id) : null;
    }

    public function keluar(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/masuk');
    }

    public function gantiSandiForm()
    {
        return view('ganti-sandi');
    }

    public function gantiSandi(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kata_sandi_lama' => ['required', 'string'],
            'kata_sandi_baru' => ['required', 'string', 'min:10'],
        ]);

        try {
            $this->akun->gantiKataSandi($request->user(), $data['kata_sandi_lama'], $data['kata_sandi_baru']);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['kata_sandi_baru' => $e->getMessage()]);
        }

        return redirect($request->user()->halamanAwal())->with('status', 'Kata sandi sudah diganti.');
    }

    /** Ringkasan: angka olahan alert dan tiket dalam cakupan; kartu periode mengikuti satu filter di kepala halaman (bawaan hari ini). Feed topiknya ada di /topik. */
    public function ringkasan(Request $request, \App\Services\Dashboard\DashboardService $dashboard)
    {
        $pengguna = $request->user();
        $rk = $this->periodeRingkasan($request);
        $rentangUtc = [$rk['mulai']->copy()->utc(), $rk['akhir']->copy()->utc()];
        // Alert dalam cakupan yang dibuat dalam periode terpilih (kartu yang mengikuti periode). Sebaran hanya data negatif,
        // supaya barisnya berjumlah sama dengan kartu Level (keputusan 10 Des 2026).
        $isuPeriode = fn () => $this->cakupan->isu($pengguna)->whereBetween('isu.created_at', $rentangUtc)->negatif();
        $hitung = $isuPeriode()->whereNotNull('satuan_wilayah_id')
            ->selectRaw('satuan_wilayah_id, count(*) as jumlah')->groupBy('satuan_wilayah_id')->toBase()->pluck('jumlah', 'satuan_wilayah_id');

        // SPK: peringkat SAW dalam cakupan pengguna. Alert pilihan juga lewat cakupan, jadi id Polda lain tidak terbuka.
        $saw = app(\App\Services\Keputusan\Saw::class)->alert($this->cakupan->isu($pengguna));
        $terpilih = $request->filled('isu')
            ? $this->cakupan->isu($pengguna)->with(['kejadian:id,judul', 'satuanWilayah:id,nama'])->find($request->integer('isu'))
            : null;
        // Tanpa pilihan: kurva gabungan semua alert dalam cakupan.
        $lacak = app(\App\Services\Keputusan\LacakLevel::class);

        $mabes = $pengguna->penugasanPeran->contains(fn ($p) => $p->cakupan?->jenis === 'mabes');
        $wilayah = $this->wilayahAtensi($hitung, null, Rentang::SEMUA, $mabes, PHP_INT_MAX);
        // Peta: satu titik per baris wilayah (Polda untuk Mabes, Polres untuk Polda); merah bila ada alert Kritis, jingga bila ada Tinggi.
        $hitungLevel = fn (array $level) => $this->wilayahAtensi($isuPeriode()->whereNotNull('satuan_wilayah_id')->whereIn('level', $level)
            ->selectRaw('satuan_wilayah_id, count(*) as jumlah')->groupBy('satuan_wilayah_id')->toBase()->pluck('jumlah', 'satuan_wilayah_id'), null, Rentang::SEMUA, $mabes, PHP_INT_MAX)['baris']->pluck('jumlah', 'id');
        $genting = $hitungLevel(['tinggi', 'kritis']);
        $kritis = $hitungLevel(['kritis']);
        $letak = Satuan::whereIn('id', $wilayah['baris']->pluck('id'))->get(['id', 'kode', 'lintang', 'bujur'])->keyBy('id');
        $titikPeta = $wilayah['baris']->map(fn (array $b) => [
            'id' => $b['id'], 'nama' => $b['nama'], 'jumlah' => $b['jumlah'], 'genting' => (int) ($genting[$b['id']] ?? 0), 'kritis' => (int) ($kritis[$b['id']] ?? 0),
            // Satuan tanpa koordinat tersimpan memakai perkiraan per kode, sama seperti halaman Peta.
            'lintang' => $letak[$b['id']]->lintang ?? Satuan::KOORDINAT[$letak[$b['id']]->kode][0] ?? null,
            'bujur' => $letak[$b['id']]->bujur ?? Satuan::KOORDINAT[$letak[$b['id']]->kode][1] ?? null,
        ])->filter(fn (array $t) => $t['lintang'] !== null && $t['bujur'] !== null)->values();

        // Hasil penanganan tiket dalam cakupan yang dibuat dalam periode, dengan aturan yang sama seperti /keputusan (LacakLevel::nilai).
        // shortcut: 3.000 tiket terbaru dinilai saat halaman dibuka; pindah ke tabel rekap bila lebih.
        $nilaiTiket = $lacak->nilaiTiket($this->cakupan->tiket($pengguna)->whereNotNull('tiket.isu_id')->whereBetween('tiket.created_at', $rentangUtc)->latest('tiket.id')->limit(3000)->with(['isu:id,level', 'satuanTujuan:id,nama'])->get());

        $topTopik = $dashboard->trenPerTopik($pengguna, 10, $rk['mulai'], $rk['akhir']);
        $postinganTopik = $dashboard->postinganTopik($pengguna, array_column($topTopik, 'kode'), $rk['mulai'], $rk['akhir']);
        // Waktu respons = ditugaskan sampai ditutup (PoinRespons), tiket Tertangani dalam cakupan yang ditutup dalam periode.
        // shortcut: 3.000 tiket terbaru dihitung saat halaman dibuka; pindah ke tabel rekap bila lebih.
        $poin = app(\App\Services\Tiket\PoinRespons::class);
        $tiketRespons = $durasi = \App\Services\Tiket\PoinRespons::denganLog(\App\Services\Tiket\PoinRespons::denganPenugasan($this->cakupan->tiket($pengguna)->where('tiket.status', StatusTiket::Tertangani)
            ->whereBetween('tiket.ditutup_pada', $rentangUtc)->latest('tiket.id')->limit(3000)))->with('satuanTujuan:id,nama')->get()
            ->map(fn (Tiket $t) => ['tiket' => $t, 'detik' => $poin->durasiDetik($t)])->sortByDesc('detik')->values();
        $durasi = $durasi->pluck('detik');
        // Rincian waktu respons: tiket yang sama dengan kartu, terlama dulu (20 teratas).
        $rinciRespons = ['daftar' => $tiketRespons->take(20), 'sisa' => max(0, $tiketRespons->count() - 20),
            'terlama' => $tiketRespons->first(), 'tercepat' => $tiketRespons->last()];

        // Pemakaian kuota hanya untuk Super Admin (Owner termasuk); semua akun lain (Mabes selain Super Admin, Polda, Polres) melihat kartu Status sistem.
        // Kuota: kredit pengambilan data hari ini terhadap batas harian SAS (sisa bulan berjalan sebagai keterangan),
        // dan panggilan Autonomus hari ini terhadap kuota hariannya (0 = tanpa kuota). Kredit dan jumlah, tanpa nominal.
        $kuota = null;
        $statusSistem = null;
        if ($pengguna->punyaPeran(\App\Enums\PeranKode::SuperAdmin)) {
            $ai = app(\App\Services\Ingesti\KuotaAi::class);
            $kredit = app(\App\Services\Ingesti\PerkiraanKredit::class);
            $kuota = ['apify' => $kredit->bulanIni(), 'apify_hari' => $kredit->hariIni(), 'kartu' => $kredit->kartu(),
                'autonomus' => ['terpakai' => $ai->pemakaianHariIni(), 'kuota' => $ai->kuota()]];
        } else {
            $status = app(\App\Services\Ingesti\StatusPengambilan::class);
            $terakhir = $status->dataTerakhir();
            $segar = $terakhir ? \App\Support\Kesegaran::dari($terakhir, $status->intervalMenit()) : null;
            $menit = $status->intervalMenit();
            $statusSistem = ['terakhir' => $terakhir, 'umur' => $segar['umur'] ?? null, 'normal' => $segar !== null && $segar['kelas'] === 'segar',
                'berikut' => config('ews.sumber.driver') === 'apify' ? app(\App\Services\Ingesti\JadwalApify::class)->slotBerikutnya() : null,
                // Selama dijeda putaran terjadwal dilewati, jadi kartu tidak menjanjikan jam berikutnya.
                'jeda' => app(\App\Services\Ingesti\KendaliPengambilan::class)->dijedaSampai(),
                'interval' => $menit < 60 ? 'tiap '.$menit.' menit' : 'tiap '.intdiv($menit, 60).' jam'];
        }

        return view('ringkasan', [
            'kuota' => $kuota,
            'statusSistem' => $statusSistem,
            'rk' => $rk,
            'topTopik' => $topTopik,
            // Postingan pada topik teramai dalam periode terpilih; grafik tren topik tetap 7 hari.
            'postinganTopik' => $postinganTopik,
            // Kartu menampilkan lima teratas; dialog rinciannya memuat semua. shortcut: paling banyak 100 data, beri halaman bila lebih.
            'potensiViral' => $dashboard->topikPotensiViral($pengguna, $rk['mulai'], $rk['akhir'], 100),
            // Perubahan dibanding periode sebelumnya (null bila tanpa pembanding atau pembandingnya kosong): persen untuk topik, poin persentase untuk bagian negatif.
            'laluTopik' => $laluTopik = $rk['banding'] ? $dashboard->postinganTopik($pengguna, array_column($topTopik, 'kode'), $rk['banding']['mulai'], $rk['banding']['akhir']) : null,
            'ubahTopik' => $this->ubahPersen($laluTopik, $postinganTopik),
            'laluNegatif' => $rk['banding'] ? $dashboard->jumlahNegatif($pengguna, $rk['banding']['mulai'], $rk['banding']['akhir']) : null,
            // Halaman kosong hanya bila cakupan memang belum punya data sama sekali, bukan karena periode terpilih sepi.
            'adaData' => $this->cakupan->isu($pengguna)->exists() || $this->cakupan->tiket($pengguna)->exists(),
            'rinciRespons' => $rinciRespons,
            'respons' => ['jumlah' => $durasi->count(), 'rata' => $durasi->avg(), 'cepat' => $durasi->min(), 'lama' => $durasi->max()],
            // Sumber angka kartu Hasil penanganan, untuk daftar di Rincian data (100 tiket terbaru).
            'tiketDinilai' => array_slice($nilaiTiket, 0, 100),
            'hasil' => array_count_values(array_column($nilaiTiket, 'nilai')) + ['berhasil' => 0, 'gagal' => 0, 'berjalan' => 0, 'dimaklumi' => 0, 'netral' => 0],
            'nilaiTerpilih' => $terpilih ? collect($nilaiTiket)->first(fn (array $n) => $n['tiket']->isu_id === $terpilih->id) : null,
            'titikPeta' => $titikPeta,
            // Akun Polda: peta dibuka di wilayah Poldanya, ada titik atau tidak.
            'bingkaiPeta' => Satuan::bingkaiPeta($this->cakupan->satuan($pengguna)->where('jenis', 'polda')->limit(2)->pluck('kode')),
            'saw' => $saw,
            'terpilih' => $terpilih,
            'grafik' => $terpilih ? $lacak->grafik($terpilih) : $this->kurvaGabungan($pengguna),
            'trenTopik' => $terpilih ? [] : $topTopik,
            'ringkas' => $dashboard->ringkas($pengguna, ringan: true, rentang: [$rk['mulai'], $rk['akhir']]),
            'sentimen' => $this->dataSentimen($request, $dashboard, $rk),
            'perPlatform' => $dashboard->perPlatform($pengguna, $rk['mulai'], $rk['akhir']),
            'wilayah' => $wilayah,
            // Alert tanpa wilayah hanya masuk cakupan nasional dan menjadi tanggung jawab Mabes.
            'tanpaWilayah' => $isuPeriode()->whereNull('satuan_wilayah_id')->count(),
        ]);
    }

    /** Isi bagian Statistik sentimen di dialog Ringkasan; dimuat ulang lewat fetch saat periode diganti. */
    public function ringkasanSentimen(Request $request, \App\Services\Dashboard\DashboardService $dashboard)
    {
        return view('ringkasan._sentimen', ['sentimen' => $this->dataSentimen($request, $dashboard), 'bolehAlarm' => $request->user()->punyaHak(Hak::MenuAlarm)]);
    }

    /** Mention base (REV-03, QC 9 Des): mention akun resmi satuan dalam cakupan, 20 satuan teratas dengan lima contoh (semua lewat "Lihat semua"), dengan cari, urut, dan pil platform. */
    public function mentionBase(Request $request, \App\Services\Dashboard\DashboardService $dashboard)
    {
        $rk = $this->periodeRingkasan($request, '/ambil-data/mention');
        $pengguna = $request->user();
        // Media lain (berita) paling belakang supaya jumlah semua pil sama dengan Semua, seperti dialog Sentimen (9 Des 2026).
        $platformPilihan = [...array_values(array_diff(\App\Enums\Platform::kodeUrut(), ['facebook_group', 'media_online'])), 'lain'];
        $platformTerpilih = in_array($request->query('platform'), $platformPilihan, true) ? $request->query('platform') : null;

        $q = mb_substr(trim((string) $request->query('q')), 0, 120);
        $urut = in_array($request->query('urut'), ['jumlah', 'negatif', 'positif', 'terbaru', 'terlama'], true) ? $request->query('urut') : 'jumlah';
        // Terbanyak dan Paling negatif: isi paling negatif dulu; Paling positif: positif dulu; Terbaru/Terlama: menurut waktu (QC 16 Des).
        $isi = $urut === 'jumlah' ? 'negatif' : $urut;
        // Saringan Polda (QC 16 Des): hanya untuk pengguna yang cakupannya lebih dari satu Polda.
        $poldaPilihan = $this->cakupan->satuan($pengguna)->where('jenis', 'polda')->where('aktif', true)->orderBy('nama')->get(['satuan.id', 'satuan.nama', 'satuan.path']);
        $poldaPilihan = $poldaPilihan->count() > 1 ? $poldaPilihan : collect();
        $polda = $poldaPilihan->firstWhere('id', $request->integer('polda'));
        $wilayah = $polda ? $this->cakupan->idSatuanTurunan($polda) : null;
        $sentimen = in_array($request->query('sentimen'), ['negatif', 'netral', 'positif', 'belum'], true) ? $request->query('sentimen') : null;
        // Satuan yang dibuka ("Lihat semua"): 50 isi terbaru, bertambah 50 tiap "Tampilkan 50 lagi" (9 Des 2026).
        $buka = mb_substr((string) $request->query('buka'), 0, 20) ?: null;
        $bukaN = min(1000, max(50, (int) $request->query('n', 50)));

        $men = $dashboard->mentionAkunResmi($pengguna, $this->cakupan->isu($pengguna), $rk['mulai'], $rk['akhir'], \App\Enums\Platform::kelompok($platformTerpilih), 20, 5, $q, $urut, kapolri: true, buka: $buka, bukaN: $bukaN, sentimen: $sentimen, isi: $isi, wilayah: $wilayah);
        // "x data belum dinilai" (QC 15 Des 2026): hitungan saja, tanpa contoh isi.
        $belumDinilai = match ($sentimen) {
            'belum' => $men['total'],
            null => $dashboard->mentionAkunResmi($pengguna, $this->cakupan->isu($pengguna), $rk['mulai'], $rk['akhir'], \App\Enums\Platform::kelompok($platformTerpilih), 1, 0, $q, kapolri: true, sentimen: 'belum', wilayah: $wilayah)['total'],
            default => null,
        };

        return view('ambil-data.mention', ['rk' => $rk, 'bolehAlarm' => $pengguna->punyaHak(Hak::MenuAlarm),
            'platformPilihan' => $platformPilihan, 'platformTerpilih' => $platformTerpilih, 'q' => $q, 'urut' => $urut, 'sentimen' => $sentimen, 'buka' => $buka, 'bukaN' => $bukaN,
            'men' => $men, 'belumDinilai' => $belumDinilai, 'poldaPilihan' => $poldaPilihan, 'polda' => $polda]);
    }

    /** Postingan satu sentimen pada periode Ringkasan: dibuka dengan mengeklik baris Negatif, Netral, atau Positif di Statistik sentimen. Baca saja, dalam cakupan pengguna. */
    public function ringkasanSentimenDaftar(Request $request, \App\Services\Dashboard\DashboardService $dashboard, string $sentimen)
    {
        $rk = $this->periodeRingkasan($request);

        $level = $sentimen === 'negatif' ? \App\Enums\LevelIsu::tryFrom((string) $request->query('level')) : null;

        return view('ringkasan._sentimen-daftar', $dashboard->postinganSentimen($request->user(), $sentimen, $rk['mulai'], $rk['akhir'], 100, \App\Enums\Platform::kelompok($this->platformSentimen($request)), $level)
            + ['sentimen' => $sentimen, 'level' => $level, 'label' => $rk['label'], 'dari' => $rk['dari'], 'sampai' => $rk['sampai'], 'bolehAlarm' => $request->user()->punyaHak(Hak::MenuAlarm)]);
    }

    /**
     * Ringkasan satu topik besar ("t…") atau kasus ("k…") untuk dialog Topik teramai: seluruh postingannya pada periode halaman
     * (angka sama dengan barisnya), bukan hanya alert utamanya. Alert tunggal tetap lewat ringkasanKasus.
     */
    public function ringkasanTopik(Request $request, string $kode, \App\Services\Dashboard\DashboardService $dashboard)
    {
        $rk = $this->periodeRingkasan($request);
        $topik = $dashboard->ringkasanTopik($request->user(), $kode, $rk['mulai'], $rk['akhir']) ?? abort(404);
        $konten = $topik['konten'];

        return view('ringkasan._topik', $topik + [
            'periode' => $rk['periode'] === 'hari' ? 'hari ini' : $rk['label'],
            'platformKonten' => collect(\App\Enums\Platform::urutkan($konten->countBy('platform'))),
            'persenNegatif' => $konten->isNotEmpty() ? (int) round($konten->where('sentimen', 'negatif')->count() / $konten->count() * 100) : null,
            'engagement' => (int) $konten->sum('engagement'),
        ]);
    }

    /**
     * Ringkasan satu data untuk dialog Topik teramai di Ringkasan, sebelum "Lanjut penanganan" membuka /alarm?id.
     * Baca saja: tidak menandai notifikasi terbaca dan tanpa aksi; hanya data dalam cakupan pengguna, apa pun status verifikasinya.
     */
    public function ringkasanKasus(Request $request, int $isu)
    {
        $data = $this->cakupan->isu($request->user())->findOrFail($isu);
        $konten = $data->sumber()->orderByRaw('engagement is null')->orderByDesc('engagement')->orderByDesc('diambil_pada')->get(['sumber_konten.*']);

        // Hitungan sama dengan halaman Data Sentimen (MenuController::alarm) supaya angkanya tidak berbeda.
        return view('ringkasan._kasus', [
            'isu' => $data,
            'konten' => $konten,
            'platformKonten' => collect(\App\Enums\Platform::urutkan($konten->countBy('platform'))),
            'belumDinilai' => $belumDinilai = $konten->isNotEmpty() && $konten->whereNotNull('sentimen')->isEmpty(),
            'persenNegatif' => $konten->isNotEmpty() && ! $belumDinilai ? (int) round($konten->where('sentimen', 'negatif')->count() / $konten->count() * 100) : null,
            'engagement' => (int) $konten->sum('engagement'),
            'namaWilayah' => $data->satuan_wilayah_id ? Satuan::whereKey($data->satuan_wilayah_id)->value('nama') : null,
        ]);
    }

    /**
     * Periode Ringkasan dari input (hari | 7 | 30 | rentang + dari/sampai, hari WIB). Nilai tidak sah, atau rentang tanpa dua tanggal sah, jatuh ke hari ini;
     * rentang: dibalik bila terbalik, paling lama 366 hari, tidak melewati hari ini. Juga memuat teks dan tautan kontrol periode di kepala halaman.
     *
     * @return array{periode: string, mulai: Carbon, akhir: Carbon, label: string, dari: string, sampai: string, judul: string, detail: string, pilihan: list<array{kode: string, judul: string, detail: string, url: string}>}
     */
    private function periodeRingkasan(Request $request, string $aksi = '/ringkasan'): array
    {
        $kini = now('Asia/Jakarta');
        // "30 hari terakhir" diganti Bulan ini dan Bulan lalu (QC 15 Des 2026); tautan lama ?periode=30 dibaca Bulan ini.
        $periode = $request->query('periode') === '30' ? 'bulan' : $request->query('periode');
        $periode = in_array($periode, ['hari', '7', 'bulan', 'bulan_lalu', 'rentang'], true) ? $periode : 'hari';
        $dari = $sampai = null;
        if ($periode === 'rentang') {
            $baca = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && ($t = Carbon::createFromFormat('!Y-m-d', $v, 'Asia/Jakarta')) && $t->format('Y-m-d') === $v ? $t : null;
            $dari = $baca($request->query('dari'));
            $sampai = $baca($request->query('sampai'));
            if ($dari === null || $sampai === null) {
                $periode = 'hari';
            } else {
                [$dari, $sampai] = $dari->gt($sampai) ? [$sampai, $dari] : [$dari, $sampai];
                $sampai = $sampai->gt($kini) ? $kini->copy()->startOfDay() : $sampai;
                $dari = $dari->gt($sampai) ? $sampai->copy() : $dari;
                $dari = $dari->diffInDays($sampai) > 365 ? $sampai->copy()->subDays(365) : $dari;
            }
        }
        $teksRentang = fn (Carbon $d, Carbon $s) => $d->isSameDay($s) ? $d->locale('id')->translatedFormat('j M Y')
            : ($d->isSameMonth($s) ? $d->format('j').'–'.$s->locale('id')->translatedFormat('j M Y')
                : $d->locale('id')->translatedFormat($d->year === $s->year ? 'j M' : 'j M Y').' – '.$s->locale('id')->translatedFormat('j M Y'));
        $hariIni = [$kini->copy()->startOfDay(), $kini->copy()->endOfDay()];
        $tujuh = [$kini->copy()->subDays(6)->startOfDay(), $kini->copy()->endOfDay()];
        $bulanIni = [$kini->copy()->startOfMonth(), $kini->copy()->endOfDay()];
        $bulanLalu = [$kini->copy()->startOfMonth()->subMonthNoOverflow(), $kini->copy()->startOfMonth()->subSecond()];
        $detailHari = $kini->copy()->locale('id')->translatedFormat('l, j M Y').' · 00.00–'.$kini->format('H.i').' WIB';
        [$mulai, $akhir] = match ($periode) {
            'hari' => $hariIni, '7' => $tujuh, 'bulan' => $bulanIni, 'bulan_lalu' => $bulanLalu,
            default => [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()],
        };
        $label = match ($periode) {
            'hari' => 'Hari ini', '7' => '7 hari terakhir', 'bulan' => 'Bulan ini', 'bulan_lalu' => 'Bulan lalu', default => $teksRentang($dari, $sampai),
        };
        $lain = $request->except(['periode', 'dari', 'sampai']);
        $pilihan = collect([
            ['hari', 'Hari ini', $detailHari],
            ['7', '7 hari terakhir', $teksRentang(...$tujuh)],
            ['bulan', 'Bulan ini', $teksRentang(...$bulanIni)],
            ['bulan_lalu', 'Bulan lalu', $teksRentang(...$bulanLalu)],
        ])->map(fn (array $p) => ['kode' => $p[0], 'judul' => $p[1], 'detail' => $p[2], 'url' => $aksi.'?'.http_build_query($lain + ['periode' => $p[0]])])->all();

        // Pembanding (QC 15 Des 2026): Hari ini vs kemarin sampai jam yang sama; 7 hari vs 7 hari sebelumnya; Bulan ini vs tanggal
        // yang sama bulan lalu (1–15 Des vs 1–15 Nov, bukan Nov penuh); Bulan lalu vs bulan sebelumnya. Rentang bebas tidak dibandingkan.
        $awalLalu = $kini->copy()->startOfMonth()->subMonthNoOverflow();
        $banding = match ($periode) {
            'hari' => ['teks' => 'vs kemarin', 'mulai' => $kini->copy()->subDay()->startOfDay(), 'akhir' => $kini->copy()->subDay()],
            '7' => ['teks' => 'vs 7 hari sebelumnya', 'mulai' => $kini->copy()->subDays(13)->startOfDay(), 'akhir' => $kini->copy()->subDays(7)->endOfDay()],
            'bulan' => ['mulai' => $awalLalu, 'akhir' => $kini->copy()->subMonthNoOverflow()->min($awalLalu->copy()->endOfMonth())],
            'bulan_lalu' => ['mulai' => $awalLalu->copy()->subMonthNoOverflow(), 'akhir' => $awalLalu->copy()->subSecond()],
            default => null,
        };
        if (in_array($periode, ['bulan', 'bulan_lalu'], true)) {
            $banding['teks'] = 'vs '.($periode === 'bulan' ? $teksRentang($banding['mulai'], $banding['akhir']) : $banding['mulai']->locale('id')->translatedFormat('F Y'));
        }

        return [
            'periode' => $periode, 'mulai' => $mulai, 'akhir' => $akhir, 'label' => $label, 'banding' => $banding,
            'dari' => $mulai->format('Y-m-d'), 'sampai' => $akhir->format('Y-m-d'),
            'judul' => $periode === 'rentang' ? 'Rentang' : $label,
            // Tanggal asli selalu tampil di bawah nama periode, mis. "Bulan ini" + "1–15 Des 2026".
            'detail' => match ($periode) { 'hari' => $detailHari, 'rentang' => $label, default => $teksRentang($mulai, $akhir) },
            'pilihan' => $pilihan, 'lain' => $lain,
        ];
    }

    private function ubahPersen(?int $lalu, int $kini): ?int
    {
        return $lalu !== null && $lalu > 0 ? (int) round(($kini - $lalu) / $lalu * 100) : null;
    }

    /** Saringan platform dialog sentimen: null (semua), medsos, lain, atau satu kode platform; selain itu diabaikan. */
    private function platformSentimen(Request $request): ?string
    {
        $p = $request->query('platform');
        $sah = array_merge(['medsos', 'lain'], array_diff(\App\Enums\Platform::kodeUrut(), ['facebook_group']));

        return is_string($p) && in_array($p, $sah, true) ? $p : null;
    }

    /** Statistik sentimen untuk periode Ringkasan. */
    private function dataSentimen(Request $request, \App\Services\Dashboard\DashboardService $dashboard, ?array $rk = null): array
    {
        $rk ??= $this->periodeRingkasan($request);

        $p = $this->platformSentimen($request);

        return $dashboard->statistikSentimen($request->user(), $rk['mulai'], $rk['akhir'], \App\Enums\Platform::kelompok($p)) + [
            'platform' => $p, 'periode' => $rk['periode'], 'label' => $rk['label'], 'dari' => $rk['dari'], 'sampai' => $rk['sampai'],
        ];
    }

    /** Topik: feed topik per kejadian (postingan sekejadian dikelompokkan) dengan saringan, urutan, dan antrean peran. */
    public function dasbor(Request $request)
    {
        $pengguna = $request->user();
        $feed = app(FeedTopik::class);
        $satuan = $this->cakupan->satuan($pengguna)->where('aktif', true)
            ->whereIn('jenis', ['polda', 'polres', 'polresta', 'polrestabes', 'polsek'])->orderBy('nama')->get(['id', 'nama', 'jenis', 'path']);
        $poldaPilihan = $satuan->where('jenis', 'polda')->values();
        $idWilayah = $request->integer('wilayah') ?: null;
        // Wilayah di luar cakupan diabaikan (cakupan data tetap berlaku di kueri).
        $idWilayah = $idWilayah !== null && $satuan->contains('id', $idWilayah) ? $idWilayah : null;
        // Pengguna satu Polda memilih sampai Polres; pengguna nasional memilih Polda (Polres tetap diterima lewat tautan).
        $opsiWilayah = $poldaPilihan->count() > 1
            ? $satuan->filter(fn (Satuan $s) => $s->jenis === 'polda' || $s->id === $idWilayah)->values()
            : $satuan->filter(fn (Satuan $s) => $s->jenis !== 'polsek' || $s->id === $idWilayah)->values();

        $cari = mb_substr(trim($request->teks('q')), 0, 120);
        // Saat mencari, semua data tersimpan ikut dicari; rentang hanya menyaring saat kolom cari kosong.
        // shortcut: pencarian kata memuat FeedTopik::MAKS_ISU alert terbaru ditambah alert lama yang memuat semua kata (FeedTopik::semua); tanpa kata
        // cari halaman memakai indeks yang dihitung database dan tidak dibatasi.
        // Tanggal Dari/Sampai (hari setempat pengguna) menggantikan pilihan rentang, juga saat mencari.
        $tanggal = static fn ($v): ?string => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
        [$tglDari, $tglSampai] = [$tanggal($request->query('dari')), $tanggal($request->query('sampai'))];
        if ($tglDari && $tglSampai && $tglDari > $tglSampai) {
            [$tglDari, $tglSampai] = [$tglSampai, $tglDari];
        }
        $hari = fn (?string $t) => $t ? \Illuminate\Support\Carbon::parse($t, \App\Support\Zona::nama()) : null;
        $jendela = $tglDari || $tglSampai ? [$hari($tglDari)?->utc(), $hari($tglSampai)?->addDay()->utc()] : null;
        $label = fn (string $t) => $hari($t)->translatedFormat('j M Y');
        $keteranganWaktu = match (true) {
            $jendela === null => null,
            $tglDari && $tglSampai => $tglDari === $tglSampai ? $label($tglDari) : $label($tglDari).' – '.$label($tglSampai),
            $tglDari !== null => 'sejak '.$label($tglDari),
            default => 'sampai '.$label($tglSampai),
        };
        $rentang = $cari !== '' || $jendela ? Rentang::SEMUA : (Rentang::kode($request->query('rentang')) ?? '24j');
        $keteranganWaktu ??= Rentang::keterangan($rentang);
        $level = $request->query('level');
        $platformKode = $request->query('platform');
        $urut = $request->query('urut');
        $f = [
            'q' => $cari,
            'level' => \App\Support\Pilihan::daftar($level, ['kritis', 'tinggi', 'sedang', 'rendah']),
            'wilayah' => $idWilayah ? $this->cakupan->idSatuanTurunan(Satuan::findOrFail($idWilayah)) : null,
            'kategori' => is_string($request->query('kategori')) && $request->query('kategori') !== '' ? mb_substr($request->query('kategori'), 0, 80) : null,
            'jenis' => in_array($request->query('jenis'), ['internal', 'eksternal'], true) ? $request->query('jenis') : null,
            'platform' => in_array($platformKode, [...array_map(fn (\App\Enums\Platform $p) => $p->value, \App\Enums\Platform::cases()), 'medsos', 'lain'], true) ? $platformKode : null,
        ];
        $urut = array_key_exists((string) $urut, FeedTopik::URUTAN) ? $urut : 'terbaru';
        $batas = min(100, max(10, $request->integer('batas', 10)));

        // Tanpa kata cari: saringan, urutan, dan hitungan dikerjakan database lewat indeks. Dengan kata cari: kartu di memori.
        // Rentang = hari kalender WIB (Rentang::mulai), sama dengan Ringkasan dan Data Sentimen.
        $jendelaFeed = $jendela ?? [Rentang::mulai($rentang), Rentang::akhir($rentang)];
        $indeks = $cari === '' ? $feed->indeks($pengguna, $jendelaFeed) : null;
        $semua = $indeks ? collect() : $feed->semua($pengguna, $jendelaFeed, $cari);
        $daftar = $feed->saring($semua, $f);
        // Unduh Excel sumber data: persis alert di dalam topik yang lolos saringan halaman ini.
        if ($request->routeIs('topik.ekspor')) {
            $id = $indeks ? $indeks->idIsu($f) : ($daftar->flatMap(fn (array $k) => $k['isu']->pluck('id'))->unique()->values()->all() ?: [0]);

            return response(app(\App\Services\Ekspor\EksporExcel::class)->isu($pengguna, $this->cakupan->isu($pengguna)->whereIn('isu.id', $id)
                ->orderByRaw("CASE level WHEN 'kritis' THEN 3 WHEN 'tinggi' THEN 2 WHEN 'sedang' THEN 1 ELSE 0 END DESC")->orderByDesc('skor')), 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => 'attachment; filename="sas-sumber-data-'.now(\App\Support\Zona::nama())->format('Ymd-His').'.xlsx"',
                ]);
        }
        $total = $indeks ? $indeks->jumlah($f) : $daftar->count();
        // Dari indeks: hanya kartu halaman ini yang dimuat lengkap.
        $kartu = ($indeks ? $feed->muat($pengguna, $indeks->halaman($f, $urut, $batas)) : $feed->urut($daftar, $urut, $f['level'] !== [], $cari)->take($batas))->map(function (array $k) use ($pengguna, $f) {
            $k = FeedTopik::sempit($k, $f['platform']);
            $k['gabung'] = false;
            $k['digabung'] = false;
            $bisaLihat = $k['tiket']->isNotEmpty() ? $this->cakupan->tiket($pengguna)->whereKey($k['tiket']->first()->id)->first() : null;
            // Gabung hanya untuk topik berkejadian: kartu satu sumber tidak punya sumber lain untuk dilampirkan.
            if ($k['kejadian_id'] && $bisaLihat && ! $bisaLihat->status->selesai() && $this->tiket->bolehLampirkan($pengguna, $bisaLihat)) {
                // Setelah digabung, semua sumber sudah tercatat: tombol diganti keterangan "Sudah digabung".
                $k['digabung'] = $this->sumberBelumDigabung($k, $bisaLihat)->isEmpty();
                $k['gabung'] = ! $k['digabung'];
            }
            $k['tiketDapatDilihat'] = $bisaLihat !== null;

            return $k;
        })->values();
        $perPlatform = $indeks ? $indeks->platform($f, ['platform']) : $feed->hitungPlatform($feed->saring($semua, $f, ['platform']));
        // Panel Topik teramai: topik (kejadian) dengan postingan terbanyak, bukan kategori kata kunci.
        $teramai = $indeks ? $indeks->teramai($f, 60) : $daftar->map(fn (array $k) => (object) ['utama' => $k['utama']->id, 'n' => FeedTopik::sempit($k, $f['platform'])['sumber']->count()])
            ->sortByDesc('n')->take(60)->values();
        $isuTeramai = Isu::query()->with('kejadian:id,judul,label')->findMany($teramai->pluck('utama'))->keyBy('id');
        $teramai = $teramai->filter(fn ($b) => $isuTeramai->has($b->utama))
            ->map(fn ($b) => ['isu' => $isuTeramai[$b->utama], 'n' => $b->n])->values();
        // Nama topik yang sama atau serupa (sinonim, atau kata satu nama ada di nama lain) digabung supaya tampil sekali.
        // shortcut: jumlah dijumlahkan per kejadian, postingan yang tertaut ke dua kejadian yang digabung terhitung dua kali, dan pencocokan berbasis kata (bukan makna); hitung distinct/ganti bila salah gabung terlihat.
        $kataBaris = $teramai->map(fn (array $b) => $this->kataTopik($b['isu']->labelPendek()));
        // Jumlah sama: nama lebih pendek dulu supaya nama panjang bergabung ke yang pendek, bukan sebaliknya.
        $teramai = $teramai->sortBy(fn (array $b, int $i) => [-$b['n'], count($kataBaris[$i])])->values();
        $kataBaris = $teramai->map(fn (array $b) => $this->kataTopik($b['isu']->labelPendek()));
        $df = array_count_values($kataBaris->flatten()->all());
        $grup = [];
        foreach ($teramai as $i => $b) {
            $kata = $kataBaris[$i];
            // Bila cocok dengan beberapa grup, pilih yang kata bersamanya paling langka (paling spesifik); seri = grup pertama.
            $pilih = null;
            $skor = PHP_INT_MAX;
            foreach ($grup as $gi => $g) {
                $sama = array_intersect($kata, $g['kata']);
                if (count($sama) >= 2 && count($sama) === min(count($kata), count($g['kata'])) && ($s = min(array_map(fn ($k) => $df[$k], $sama))) < $skor) {
                    [$pilih, $skor] = [$gi, $s];
                }
            }
            if ($pilih === null) {
                $grup[] = ['kata' => $kata, 'baris' => [$b]];
            } else {
                $grup[$pilih]['baris'][] = $b;
            }
        }
        $teramai = collect($grup)->map(fn ($g) => [
            'isu' => collect($g['baris'])->sortByDesc(fn (array $b) => [$b['isu']->level->urutan(), $b['n']])->first()['isu'],
            'n' => collect($g['baris'])->sum('n'),
        ])->sortByDesc('n')->take(15)->values();
        // Saran kata serupa dari Autonomus; yang ditampilkan hanya kata yang memang ada hasilnya di data tersimpan.
        $saranCari = collect();
        if ($cari !== '' && ($konfigurasiAi = app(PengaturanAi::class)->aktif())) {
            $kunciSaran = 'cari.saran.v3.'.md5(mb_strtolower($cari));
            $saran = Cache::get($kunciSaran);
            if (! is_array($saran)) {
                $saran = app(KlasifikasiAi::class)->saranKata($konfigurasiAi, $cari);
                // Jawaban gagal hanya diingat sebentar supaya tiap muat ulang tidak menunggu penyedia Autonomus lagi.
                Cache::put($kunciSaran, $saran ?? [], $saran ? now()->addDay() : now()->addMinutes(10));
            }
            $saranCari = collect($saran ?? [])->mapWithKeys(fn (string $kata) => [$kata => $feed->saring($semua, ['q' => $kata] + $f)->count()])
                ->filter()->sortDesc()->take(5);
        }

        $bolehVerifikasi = $pengguna->punyaHak(Hak::IsuVerifikasi);
        // Tombol "Buat tiket" menaut ke /alarm; tanpa hak menu itu kliknya berakhir 403.
        $bolehBuat = $pengguna->punyaHak(Hak::TiketBuat) && $pengguna->punyaHak(Hak::MenuAlarm);

        $tiketCocok = $f['q'] !== '' && $this->cakupan->bisaMelihatTiket($pengguna)
            ? $this->cakupan->tiket($pengguna)->where(fn (Builder $w) => $w->whereMengandung('nomor', $f['q']))->latest('id')->limit(5)->get(['id', 'nomor', 'ringkasan'])
            : collect();

        return view('dasbor', [
            'kartu' => $kartu, 'total' => $total, 'batas' => $batas, 'terpotong' => $feed->terpotong,
            'f' => $f + ['wilayahId' => $idWilayah, 'dari' => $tglDari, 'sampai' => $tglSampai], 'urut' => $urut, 'rentang' => $rentang, 'opsiWilayah' => $opsiWilayah,
            'keteranganWaktu' => $keteranganWaktu,
            'perPlatform' => $perPlatform, 'totalPostingan' => (int) $perPlatform->sum(),
            // Dengan pil platform: hanya postingan kelompok itu, sama dengan angka di pil.
            'postinganHasil' => (int) ($indeks ? $indeks->platform($f) : $feed->hitungPlatform($daftar))
                ->when($f['platform'], fn ($c) => $c->only(\App\Enums\Platform::kelompok($f['platform'])))->sum(),
            'teramai' => $teramai,
            'wilayahAtensi' => $this->wilayahAtensi($indeks ? $indeks->wilayah($f) : $daftar->whereNotNull('wilayah_id')->countBy('wilayah_id'), $idWilayah, $rentang, $pengguna->penugasanPeran->contains(fn ($p) => $p->cakupan?->jenis === 'mabes')),
            'antrean' => $this->antreanAnda($pengguna),
            'jumlahDiabaikan' => $this->cakupan->isu($pengguna)->where('status_verifikasi', StatusVerifikasi::TidakRelevan->value)->count(),
            'tiketCocok' => $tiketCocok, 'saranCari' => $saranCari,
            'bolehVerifikasi' => $bolehVerifikasi, 'bolehBuat' => $bolehBuat,
            'scrapNow' => $pengguna->punyaHak(Hak::PengambilanManual) ? [
                'aktif' => config('ews.sumber.driver') === 'apify',
                'menunggu' => app(\App\Services\Ingesti\PenarikanSegera::class)->sibuk(),
            ] : null,
        ]);
    }

    /**
     * Antrean peran: angka sama dengan lencana sidebar dan halaman tujuannya.
     *
     * @return list<array{url: string, jumlah: int, judul: string, sla: bool}>
     */
    private function antreanAnda(Pengguna $pengguna): array
    {
        $peringatanMenit = (int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('sla_peringatan_menit');
        $bisaTiket = $this->cakupan->bisaMelihatTiket($pengguna);
        $antrean = [];
        if ($pengguna->punyaHak(Hak::IsuVerifikasi) && $pengguna->punyaHak(Hak::MenuAlarm)) {
            $antrean[] = ['url' => '/alarm?verifikasi=menunggu', 'jumlah' => $this->cakupan->isu($pengguna)->where('status_verifikasi', StatusVerifikasi::Menunggu->value)->count(), 'judul' => 'sentimen menunggu verifikasi', 'sla' => false];
        }
        if ($pengguna->punyaHak(Hak::TiketBuat) && $pengguna->punyaHak(Hak::MenuAlarm)) {
            $antrean[] = ['url' => '/alarm?siap_tiket=1', 'sla' => $this->cakupan->isu($pengguna)->terlambatTiket()->exists(), 'judul' => 'sentimen terkirim menunggu tiket',
                'jumlah' => $this->cakupan->isu($pengguna)->where('status_verifikasi', StatusVerifikasi::Dikirim->value)->whereDoesntHave('tiket')->count()];
        }
        if ($pengguna->punyaHak(Hak::MenuSpkt)) {
            // Sama dengan daftar /spkt dan badge-nya: Terkirim dan Dalam penanganan.
            $antrean[] = ['url' => '/spkt', 'sla' => false, 'judul' => 'tiket menunggu atau sedang ditangani',
                'jumlah' => $this->cakupan->tiket($pengguna)->whereIn('status', ['terkirim', 'dalam_penanganan'])->count()];
        }
        if ($pengguna->punyaHak(Hak::MenuEskalasi)) {
            $antrean[] = ['url' => '/eskalasi', 'sla' => true, 'judul' => 'tiket terlambat penanganan',
                'jumlah' => $this->cakupan->tiket($pengguna)->whereNotIn('status', StatusTiket::nilaiSelesai())->where('sla_batas_at', '<', now())->count()];
        }
        if ($bisaTiket) {
            if ($pengguna->punyaHak(Hak::MenuEskalasi)) {
                $antrean[] = ['url' => '/eskalasi#escalation-soon-title', 'sla' => false, 'judul' => 'tiket hampir terlambat penanganan ('.\App\Support\Zona::durasi($peringatanMenit).' ke depan)',
                    'jumlah' => $this->cakupan->tiket($pengguna)->whereNotIn('status', StatusTiket::nilaiSelesai())->whereBetween('sla_batas_at', [now(), now()->addMinutes($peringatanMenit)])->count()];
            }
            $antrean[] = ['url' => '/tiket?status=menunggu_validasi', 'jumlah' => $this->cakupan->tiket($pengguna)->where('status', StatusTiket::MenungguValidasi->value)->count(), 'judul' => 'tiket menunggu validasi', 'sla' => false];
        }

        return $antrean;
    }

    /** Gabungkan sumber kejadian yang belum bertiket ke tiket yang sudah ada sebagai komentar (tanpa membuat tiket baru). */
    public function gabungKeTiket(Request $request, int $id): RedirectResponse
    {
        $feed = app(FeedTopik::class);
        $kartu = $feed->kartuKejadian($request->user(), $id);
        abort_if($kartu === null, 404);
        $tiket = $kartu['tiket']->first();
        abort_if($tiket === null, 404, 'Topik ini belum punya tiket.');
        $tiket = $this->cakupan->tiket($request->user())->whereKey($tiket->id)->firstOrFail();

        $baru = $this->sumberBelumDigabung($kartu, $tiket);
        if ($baru->isEmpty()) {
            return back()->with('status', 'Semua sumber topik ini sudah tercatat di tiket '.$tiket->nomor.'.');
        }

        $isi = 'Topik "'.$kartu['judul'].'" memuat '.$baru->count()." sumber tambahan:\n".$baru->map(
            fn (SumberKonten $s) => '- '.\App\Enums\Platform::label($s->platform).($s->akun ? ' @'.$s->akun : '').' '.($s->tautanPublik() ?? '(tanpa tautan)').' [#'.$s->id.']'
        )->implode("\n");
        try {
            $this->tiket->lampirkanSumberTopik($tiket, $request->user(), $isi);
        } catch (AuthorizationException|DomainException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return back()->with('status', $baru->count().' sumber topik dilampirkan ke tiket '.$tiket->nomor.'. Tidak ada tiket baru.');
    }

    /** Sumber kartu topik yang belum bertiket dan belum dilampirkan ke tiket ini (penanda [#id] di komentar). */
    private function sumberBelumDigabung(array $kartu, Tiket $tiket): Collection
    {
        $idSumber = $kartu['sumber']->pluck('id');
        $idBertiket = Mention::query()->whereIn('sumber_konten_id', $idSumber)
            ->whereIn('isu_id', Tiket::query()->whereNotNull('isu_id')->select('isu_id'))->pluck('sumber_konten_id')->map(fn ($id) => (int) $id)->all();
        $komentar = \App\Models\TiketKomentar::where('tiket_id', $tiket->id)->where('isi', 'like', '%[#%')->pluck('isi')->implode("\n");

        return $kartu['sumber']->reject(fn (SumberKonten $s) => in_array((int) $s->id, $idBertiket, true) || str_contains($komentar, '[#'.$s->id.']'));
    }

    /** Unduhan agregat volume per platform (CSV atau PDF), sebelumnya di Ringkasan. */
    public function unduhVolumePlatform(Request $request, string $format)
    {
        $pengguna = $request->user();
        $idWilayah = $request->integer('wilayah') ?: null;
        if ($idWilayah !== null && ! $this->cakupan->satuan($pengguna)->whereKey($idWilayah)->exists()) {
            $idWilayah = null;
        }
        $rentang = Rentang::kode($request->query('rentang')) ?? '24j';
        $volume = $this->volumePlatform($pengguna, $idWilayah, $rentang);

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($volume) {
                $output = fopen('php://output', 'w');
                fputcsv($output, ['Platform', 'Jumlah konten'], escape: '');
                foreach ($volume['platform'] as $platform => $jumlah) {
                    fputcsv($output, [$platform, $jumlah], escape: '');
                }
                fclose($output);
            }, 'sas-volume-platform.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }

        return Pdf::loadView('dasbor-platform-pdf', [
            'platform' => $volume['platform']->map(fn (int $jumlah, string $kode) => ['nama' => \App\Enums\Platform::label($kode), 'jumlah' => $jumlah])->values(),
            'cakupan' => $idWilayah ? Satuan::find($idWilayah)?->nama : 'Semua dalam wilayah',
            'periode' => Rentang::keterangan($rentang),
            'dataPer' => $volume['data_per'],
            'jumlahMention' => $volume['mention_total'],
            'zona' => \App\Support\Zona::nama(),
            'labelZona' => \App\Support\Zona::label(),
        ])->setPaper('a4')->download('sas-volume-platform.pdf')->header('Cache-Control', 'private, no-store');
    }

    public function dasborPimpinan(Request $request)
    {
        // Menu Pimpinan disembunyikan (config ews.pimpinan_tampil); alamat lama dialihkan ke Ringkasan.
        if (! config('ews.pimpinan_tampil')) {
            return redirect('/ringkasan');
        }
        $pengguna = $request->user();

        $dasar = $this->cakupan->tiket($pengguna)->whereNotIn('status', StatusTiket::nilaiSelesai());
        $prioritas = in_array($request->query('prioritas'), ['kritis', 'tinggi', 'lewat_sla', 'tanpa_pic'], true) ? $request->query('prioritas') : null;
        $status = \App\Support\Pilihan::daftar($request->query('status'), ['baru', 'terkirim', 'dalam_penanganan', 'konfirmasi_lapangan', 'menunggu_validasi', 'dikembalikan']);
        $cari = trim($request->teks('q'));
        $satuan = $request->integer('satuan') ?: null;
        $satuanIds = (clone $dasar)->distinct()->pluck('satuan_tujuan_id');
        $satuanPilihan = Satuan::query()->whereIn('id', $satuanIds)->whereIn('jenis', ['mabes', 'polda'])->orderBy('nama')->get(['id', 'nama']);
        $isuPrioritas = fn () => $this->cakupan->isu($pengguna)->whereIn('level', [LevelIsu::Tinggi->value, LevelIsu::Kritis->value]);
        // Tiga Polda dengan isu Tinggi/Kritis terbanyak secara nasional: isu di Polres dan Polsek dihitung ke Polda induknya
        // (dari path), sama dengan daftar /alarm?wilayah={polda}&level=kritis,tinggi&verifikasi=semua yang memuat turunannya.
        $perWilayah = $isuPrioritas()->whereNotNull('satuan_wilayah_id')
            ->selectRaw('satuan_wilayah_id, count(*) as jumlah')->groupBy('satuan_wilayah_id')->pluck('jumlah', 'satuan_wilayah_id');
        $path = Satuan::query()->whereIn('id', $perWilayah->keys())->pluck('path', 'id');
        $namaPolda = Satuan::query()->where('jenis', 'polda')->pluck('nama', 'id');
        $perPolda = [];
        foreach ($perWilayah as $id => $jumlah) {
            $idPolda = collect(explode('/', (string) ($path[$id] ?? '')))->filter()->map(fn ($x) => (int) $x)->first(fn ($x) => $namaPolda->has($x));
            if ($idPolda) {
                $perPolda[$idPolda] = ($perPolda[$idPolda] ?? 0) + (int) $jumlah;
            }
        }
        arsort($perPolda);
        $angkaPolda = Satuan::angkaBerjenjang(array_keys($perPolda));
        $wilayahPrioritas = collect(array_slice($perPolda, 0, 8, true))
            ->map(fn (int $jumlah, int $id) => ['id' => $id, 'nama' => $namaPolda[$id], 'jumlah' => $jumlah,
                'tiket_aktif' => $angkaPolda[$id]['tiket_aktif'], 'terlambat' => $angkaPolda[$id]['terlambat']])->values();

        // Alert Tinggi/Kritis baru per hari (WIB) selama 7 hari; dikelompokkan di PHP karena basis data menyimpan UTC.
        $zona = \App\Support\Zona::nama();
        $hari = collect(range(6, 0))->mapWithKeys(fn ($n) => [now($zona)->subDays($n)->toDateString() => ['kritis' => 0, 'tinggi' => 0, 'topik' => []]])->all();
        $isuHari = $isuPrioritas()->where('isu.created_at', '>=', now($zona)->subDays(6)->startOfDay())->get(['isu.created_at', 'isu.level', 'isu.kata_kunci_id']);
        $topikKata = \App\Models\KataKunci::whereIn('id', $isuHari->pluck('kata_kunci_id')->unique())->pluck('topik', 'id');
        foreach ($isuHari as $i) {
            $tgl = $i->created_at->timezone($zona)->toDateString();
            if (isset($hari[$tgl])) {
                $hari[$tgl][$i->level->value]++;
                $label = \App\Support\Kategori::label($topikKata[$i->kata_kunci_id] ?? null, 'Tanpa topik');
                $hari[$tgl]['topik'][$label] = ($hari[$tgl]['topik'][$label] ?? 0) + 1;
            }
        }
        foreach ($hari as &$h) {
            arsort($h['topik']);
        }
        unset($h);
        $topik = $isuPrioritas()->join('kata_kunci', 'kata_kunci.id', '=', 'isu.kata_kunci_id')
            ->selectRaw('kata_kunci.topik as topik, count(*) as n')->groupBy('kata_kunci.topik')->orderByDesc('n')->limit(6)
            ->pluck('n', 'topik');
        // Label => kode, supaya tiap baris kartu Topik bisa membuka Antrean alert dengan saringan topiknya.
        $kodeTopik = $topik->keys()->mapWithKeys(fn ($t) => [\App\Support\Kategori::label($t, 'Tanpa topik') => $t]);
        $topik = $topik->mapWithKeys(fn ($n, $t) => [\App\Support\Kategori::label($t, 'Tanpa topik') => (int) $n]);
        $isuTeratas = $isuPrioritas()->where('status_verifikasi', '!=', StatusVerifikasi::TidakRelevan->value)
            ->with(['kataKunci:id,topik', 'satuanWilayah:id,nama', 'tiket' => fn ($q) => $q->latest('id'), 'sumberLevel' => fn ($q) => $q->select('sumber_konten.*')])
            ->orderByRaw("CASE level WHEN 'kritis' THEN 0 ELSE 1 END")->orderByDesc('skor')->limit(5)->get();

        $daftar = (clone $dasar)
            ->when($satuan && $satuanIds->contains($satuan), fn ($q) => $q->where('satuan_tujuan_id', $satuan))
            ->when($cari !== '', fn ($q) => $q->where(fn ($w) => $w->whereMengandung('nomor', $cari)->orWhereMengandung('ringkasan', $cari)))
            ->when($prioritas === 'kritis', fn ($q) => $q->where('tingkat_urgensi', 'kritis'))
            ->when($prioritas === 'tinggi', fn ($q) => $q->whereIn('tingkat_urgensi', ['tinggi', 'kritis']))
            ->when($prioritas === 'lewat_sla', fn ($q) => $q->where('sla_batas_at', '<', now()))
            ->when($prioritas === 'tanpa_pic', fn ($q) => $q->whereNull('pic_pengguna_id'))
            ->when($status, fn ($q) => $q->whereIn('status', $status))
            ->with(['satuanTujuan:id,nama', 'pic:id,nama', 'isu:id,level'])
            ->orderByRaw("CASE tingkat_urgensi WHEN 'kritis' THEN 0 WHEN 'tinggi' THEN 1 ELSE 2 END")
            ->orderBy('sla_batas_at')->paginate(15)->withQueryString();

        return view('dasbor-pimpinan', [
            'tiket' => $daftar,
            'prioritas' => $prioritas,
            'status' => \App\Support\Pilihan::teks($status),
            'cari' => $cari,
            'satuan' => $satuan,
            'satuanPilihan' => $satuanPilihan,
            'ringkas' => [
                'kritis' => (clone $dasar)->where('tingkat_urgensi', 'kritis')->count(),
                'tinggi_kritis' => (clone $dasar)->whereIn('tingkat_urgensi', ['tinggi', 'kritis'])->count(),
                'lewat_sla' => (clone $dasar)->where('sla_batas_at', '<', now())->count(),
                'tanpa_pic' => (clone $dasar)->whereNull('pic_pengguna_id')->count(),
                'total' => (clone $dasar)->count(),
            ],
            'wilayahPrioritas' => $wilayahPrioritas,
            'jumlahPolda' => count($perPolda),
            'isuRingkas' => [
                'kritis' => $isuPrioritas()->where('level', LevelIsu::Kritis->value)->count(),
                'tinggi' => $isuPrioritas()->where('level', LevelIsu::Tinggi->value)->count(),
                'menunggu' => $isuPrioritas()->where('status_verifikasi', StatusVerifikasi::Menunggu->value)->count(),
            ],
            'tren' => $hari,
            'topik' => $topik,
            'kodeTopik' => $kodeTopik,
            'isuTeratas' => $isuTeratas,
        ]);
    }

    /**
     * Ringkasan nasional untuk pemantauan Kapolri. Tiket dan tabel per Polda melewati filter cakupan; angka isu yang
     * menaut ke Antrean alert memakai cakupan isu pengguna yang sama dengan daftar tujuannya.
     */
    public function dasborKapolri(Request $request)
    {
        if (! config('ews.pimpinan_tampil')) {
            return redirect('/ringkasan');
        }
        $tiketAktif = Tiket::query()->whereNotIn('status', StatusTiket::nilaiSelesai());
        $isuPrioritas = $this->cakupan->isu($request->user())->whereIn('level', [LevelIsu::Tinggi->value, LevelIsu::Kritis->value]);
        $poldas = Satuan::query()->where('jenis', 'polda')->where('aktif', true)->orderBy('nama')->get(['id', 'nama', 'path']);
        $angka = Satuan::angkaBerjenjang($poldas->modelKeys());
        $poldas = $poldas->map(fn (Satuan $polda) => ['nama' => $polda->nama, ...$angka[$polda->id]])
            ->sortBy([['terlambat', 'desc'], ['tiket_aktif', 'desc'], ['isu_prioritas', 'desc'], ['nama', 'asc']])->values();

        return view('dasbor-kapolri', [
            'ringkas' => [
                'isu_prioritas' => (clone $isuPrioritas)->count(),
                'menunggu_verifikasi' => $this->cakupan->isu($request->user())->where('status_verifikasi', StatusVerifikasi::Menunggu->value)->count(),
                'tiket_aktif' => (clone $tiketAktif)->count(),
                'menunggu_validasi' => (clone $tiketAktif)->where('status', StatusTiket::MenungguValidasi->value)->count(),
                'terlambat' => (clone $tiketAktif)->where('sla_batas_at', '<', now())->count(),
            ],
            'poldas' => $poldas,
            'isu' => (clone $isuPrioritas)->where('status_verifikasi', '!=', StatusVerifikasi::TidakRelevan->value)->with(['kataKunci:id,topik', 'satuanWilayah:id,nama', 'sumberLevel' => fn ($q) => $q->select('sumber_konten.*')])
                ->orderByRaw("CASE level WHEN 'kritis' THEN 0 ELSE 1 END")->orderByDesc('skor')->limit(8)->get(),
            'tikets' => (clone $tiketAktif)->with('satuanTujuan:id,nama')
                ->orderByRaw("CASE WHEN sla_batas_at < ? THEN 0 ELSE 1 END", [now()])
                ->orderBy('sla_batas_at')->limit(10)->get(),
        ]);
    }

    /**
     * Volume konten per platform dalam wilayah dan jendela terpilih, untuk unduhan agregat di Laporan.
     *
     * @return array{platform: \Illuminate\Support\Collection<string, int>, data_per: ?Carbon, mention_total: int}
     */
    private function volumePlatform(Pengguna $pengguna, ?int $idWilayah, string $rentang): array
    {
        $isu = $this->cakupan->isu($pengguna);
        if ($idWilayah !== null) {
            $isu->whereIn('satuan_wilayah_id', $this->cakupan->idSatuanTurunan(Satuan::findOrFail($idWilayah)));
        }
        $mention = Mention::whereIn('isu_id', (clone $isu)->select('isu.id'));
        $konten = SumberKonten::whereIn('id', (clone $mention)->select('sumber_konten_id'));
        $terbaru = (clone $konten)->max('diambil_pada');
        // Jendela = waktu masuk sistem dalam hari kalender WIB (Rentang::mulai), sama dengan Ringkasan dan halaman Platform.
        Rentang::saring($konten, 'created_at', $rentang);
        $mention->whereIn('sumber_konten_id', (clone $konten)->select('id'));

        return [
            'data_per' => collect([$terbaru, \App\Models\PengambilanLog::whereIn('status', ['berhasil', 'sebagian'])->max('selesai')])
                ->filter()->map(fn ($waktu) => Carbon::parse($waktu))->max()?->setTimezone('Asia/Jakarta'),
            'mention_total' => (clone $mention)->count(),
            'platform' => collect(\App\Enums\Platform::urutkan((clone $konten)->select('platform', DB::raw('count(*) as jumlah'))->groupBy('platform')->pluck('jumlah', 'platform'))),
        ];
    }

    /**
     * Kurva gabungan cakupan pengguna, ditambah tiga wilayah penyebab kenaikan 24 jam terakhir: per Polda untuk
     * Mabes, per Polres untuk Polda (aturan gulung yang sama dengan sebaran wilayah).
     */
    private function kurvaGabungan(Pengguna $pengguna): array
    {
        $grafik = app(\App\Services\Keputusan\LacakLevel::class)->gabungan($this->cakupan->isu($pengguna));
        $mabes = $pengguna->penugasanPeran->contains(fn ($p) => $p->cakupan?->jenis === 'mabes');

        $poin = collect($grafik['per_satuan'])->map(fn ($poin) => (int) round($poin))->filter();

        return $grafik + ['wilayah' => $this->wilayahAtensi($poin->except(0), null, Rentang::SEMUA, $mabes, 3), 'tanpa_wilayah' => $poin->get(0, 0)];
    }

    /**
     * Isu per wilayah digulung ke satu tingkat supaya Polda dan Polres tidak bercampur: Polda bila yang terlihat
     * lebih dari satu Polda, selain itu Polres (Polsek digulung ke Polres). Isu yang hanya dikenali di tingkat Polda
     * dicatat terpisah pada mode Polres.
     *
     * @return array{baris: \Illuminate\Support\Collection<int, array{nama: string, jumlah: int, tautan: string}>, tingkat: string, polda: ?string, hanya_polda: int}
     */
    private function wilayahAtensi(Collection $hitung, ?int $idWilayah, string $rentang, bool $mabes = false, int $maks = 6): array
    {
        $satuan = Satuan::whereIn('id', $hitung->keys())->get(['id', 'nama', 'jenis', 'path']);
        $idLeluhur = $satuan->flatMap(fn (Satuan $s) => array_filter(explode('/', (string) $s->path)))->map(fn ($id) => (int) $id)->unique();
        $semua = Satuan::whereIn('id', $idLeluhur)->get(['id', 'nama', 'jenis', 'path'])->keyBy('id');
        $leluhur = function (Satuan $s, array $jenis) use ($semua): ?Satuan {
            foreach (array_reverse(array_filter(explode('/', (string) $s->path))) as $id) {
                $kandidat = $semua->get((int) $id);
                if ($kandidat && in_array($kandidat->jenis, $jenis, true)) {
                    return $kandidat;
                }
            }

            return null;
        };

        $polda = $satuan->map(fn (Satuan $s) => $leluhur($s, ['polda']))->filter()->unique('id');
        $fokus = $idWilayah ? Satuan::find($idWilayah) : null;
        // Akun Mabes selalu melihat per Polda (nasional), kecuali sedang menyaring satu Polda; akun Polda melihat per Polres.
        $poldaFokus = $fokus && $fokus->jenis === 'polda' ? $fokus : (! $mabes && $polda->count() === 1 ? $polda->first() : null);
        $hanyaPolda = 0;
        $gulung = [];

        foreach ($satuan as $s) {
            $jumlah = (int) $hitung[$s->id];
            $kunci = $poldaFokus
                ? $leluhur($s, ['polres', 'polresta', 'polrestabes'])
                : $leluhur($s, ['polda']);
            if ($kunci === null) {
                $poldaFokus && $s->jenis === 'polda' ? $hanyaPolda += $jumlah : null;

                continue;
            }
            $gulung[$kunci->id] = ['satuan' => $kunci, 'jumlah' => ($gulung[$kunci->id]['jumlah'] ?? 0) + $jumlah];
        }

        $baris = collect($gulung)->sortByDesc('jumlah')->take($maks)->map(fn (array $g) => [
            'id' => $g['satuan']->id,
            'nama' => $g['satuan']->nama,
            'jumlah' => $g['jumlah'],
            'tautan' => '/topik?'.http_build_query(['wilayah' => $g['satuan']->id, 'rentang' => $rentang]),
        ])->values();

        return ['baris' => $baris, 'tingkat' => $poldaFokus ? 'Polres' : 'Polda', 'polda' => $poldaFokus?->nama, 'hanya_polda' => $hanyaPolda];
    }

    public function tiketIndex(Request $request)
    {
        $filter = $this->filterTiket($request);
        $dasar = $this->queryDasarTiket($request, $filter);
        $tiket = $this->queryTiket(clone $dasar, $filter)->with('isu:id,level')
            ->withCount(['penerimaWajib as penerima_count', 'penerimaWajib as penerima_selesai_count' => fn (Builder $q) => $q->whereHas('bukti', fn (Builder $b) => $b->where('tahap', 'penyelesaian'))])
            ->paginate(20)->withQueryString();

        $jumlahStatus = (clone $dasar)->selectRaw('status, count(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');

        return view('tiket.index', [
            'tiket' => $tiket,
            'bisaLihatTiket' => $this->cakupan->bisaMelihatTiket($request->user()),
            'satuan' => $filter['satuan'] ? Satuan::find($filter['satuan']) : null,
            'status' => $filter['status'],
            'cari' => $filter['q'],
            'tingkat' => \App\Support\Pilihan::teks($filter['tingkat']),
            'urut' => $filter['urut'],
            'rentang' => $filter['rentang'],
            'dari' => $filter['dari'],
            'sampai' => $filter['sampai'],
            'wilayahFilter' => $filter['wilayah'],
            'jumlahStatus' => $jumlahStatus,
            'jumlahLewat' => (clone $dasar)->whereNotIn('status', StatusTiket::nilaiSelesai())->where('sla_batas_at', '<', now())->count(),
        ]);
    }

    private function filterTiket(Request $request): array
    {
        return [
            'satuan' => $request->integer('satuan') ?: null,
            'status' => in_array($request->query('status'), ['aktif', 'baru', 'ditangani', 'terkirim', 'dalam_penanganan', 'konfirmasi_lapangan', 'menunggu_validasi', 'tertangani', 'dikembalikan', 'lewat_sla'], true) ? $request->query('status') : null,
            'q' => is_string($request->query('q')) ? trim($request->query('q')) : '',
            'tingkat' => \App\Support\Pilihan::daftar($request->query('tingkat'), ['kritis', 'tinggi', 'sedang', 'rendah']),
            'urut' => in_array($request->query('urut'), ['sla', 'diperbarui', 'tingkat'], true) ? $request->query('urut') : 'terbaru',
            // Rentang waktu tiket dibuat, daftar yang sama dengan Data Sentimen; tanpa pilihan = semua waktu.
            'rentang' => Rentang::kode($request->query('rentang')) ?? Rentang::SEMUA,
            // Tanggal dibuat (Y-m-d, WIB) dari kartu Tiket di Ringkasan; menggantikan rentang bila diisi.
            'dari' => $this->tanggalTiket($request->query('dari')),
            'sampai' => $this->tanggalTiket($request->query('sampai')),
            'wilayah' => app(\App\Services\Wilayah\FilterWilayah::class)->siapkan($request->user(), $request->integer('polda') ?: null, null),
        ];
    }

    private function tanggalTiket(mixed $nilai): ?string
    {
        $tanggal = is_string($nilai) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $nilai) : false;

        return $tanggal && $tanggal->format('Y-m-d') === $nilai ? $nilai : null;
    }

    private function queryDasarTiket(Request $request, array $filter): Builder
    {
        return $this->cakupan->tiket($request->user())
            ->when($filter['satuan'], fn ($q) => $q->where('satuan_tujuan_id', $filter['satuan']))
            ->when($filter['wilayah']['idsFilter'] !== null, fn ($q) => $q->whereIn('satuan_tujuan_id', $filter['wilayah']['idsFilter']))
            ->when($filter['dari'], fn ($q, $dari) => $q->where('created_at', '>=', Carbon::parse($dari, 'Asia/Jakarta')->startOfDay()->utc()))
            ->when($filter['sampai'], fn ($q, $sampai) => $q->where('created_at', '<=', Carbon::parse($sampai, 'Asia/Jakarta')->endOfDay()->utc()))
            ->when(! $filter['dari'] && ! $filter['sampai'], fn ($q) => Rentang::saring($q, 'created_at', $filter['rentang']))
            ->when($filter['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->whereMengandung('nomor', $filter['q'])->orWhereMengandung('ringkasan', $filter['q'])));
    }

    private function queryTiket(Builder $dasar, array $filter): Builder
    {
        $tiket = $dasar
            ->when($filter['status'] === 'aktif', fn ($q) => $q->whereNotIn('status', StatusTiket::nilaiSelesai()))
            // Sama dengan hitungan jumlahLewat dan Ringkasan.
            ->when($filter['status'] === 'lewat_sla', fn ($q) => $q->whereNotIn('status', StatusTiket::nilaiSelesai())->where('sla_batas_at', '<', now()))
            ->when($filter['status'] === 'baru', fn ($q) => $q->whereIn('status', ['baru', 'terkirim']))
            ->when($filter['status'] === 'ditangani', fn ($q) => $q->whereIn('status', ['dalam_penanganan', 'konfirmasi_lapangan', 'dikembalikan']))
            ->when($filter['status'] && ! in_array($filter['status'], ['aktif', 'lewat_sla', 'baru', 'ditangani'], true), fn ($q) => $q->where('status', $filter['status']))
            ->when($filter['tingkat'], fn ($q) => $q->whereIn('tingkat_urgensi', $filter['tingkat']))
            ->with('satuanTujuan:id,nama')->denganGambarSumber();

        return match ($filter['urut']) {
            'diperbarui' => $tiket->orderByDesc('updated_at')->orderByDesc('id'),
            'tingkat' => $tiket->orderByRaw("CASE tingkat_urgensi WHEN 'kritis' THEN 0 WHEN 'tinggi' THEN 1 WHEN 'sedang' THEN 2 ELSE 3 END")->orderByDesc('id'),
            // Antrean kerja: tiket terbuka dengan batas penanganan terdekat di atas, yang sudah tertangani di bawah.
            'sla' => $tiket->orderByRaw("CASE WHEN status = 'tertangani' THEN 1 ELSE 0 END")
                ->orderByRaw('CASE WHEN sla_batas_at IS NULL THEN 1 ELSE 0 END')->orderBy('sla_batas_at')->orderByDesc('id'),
            // Terbaru, tetapi yang masih berjalan di atas: tiket selesai tidak menutupi yang perlu ditindak.
            default => $tiket->orderByRaw('CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END', StatusTiket::nilaiSelesai())->orderByDesc('created_at')->orderByDesc('id'),
        };
    }

    public function tiketShow(Request $request, int $id)
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->denganGambarSumber()
            ->with(['satuanTujuan', 'pic', 'statusLog', 'komentar.pengguna.penugasanPeran.peran', 'komentar.pengguna.penugasanPeran.cakupan', 'bukti.disposisi.satuan', 'bukti.pengunggah', 'disposisi.satuan', 'disposisi.bukti', 'disposisi.anak', 'disposisi.perintah', 'hasilCek', 'isu.sumber', 'perintah'])
            ->firstOrFail();

        $hak = $this->tiket->hakUntuk($request->user(), $tiket);
        $punya = fn (Hak $boleh) => in_array($boleh->value, $hak, true);
        $status = $tiket->status;
        $bisaDiajukan = in_array($status, [StatusTiket::DalamPenanganan, StatusTiket::KonfirmasiLapangan, StatusTiket::Dikembalikan], true);
        $aksi = $this->aksiTersedia($request->user(), $tiket);
        // Tombol yang pasti ditolak tidak ditawarkan; kartu tugas menampilkan apa yang masih kurang.
        $terhalang = collect([
            'tertangani' => $status === StatusTiket::MenungguValidasi ? $this->tiket->kurangUntukTutup($tiket) : null,
            'menunggu_validasi' => $bisaDiajukan ? $this->tiket->kurangUntukValidasi($tiket, $tiket->penerimaWajib()->exists()) : null,
        ])->filter(fn ($pesan, $kode) => $pesan !== null && $aksi->contains('kode', $kode))
            ->mapWithKeys(fn ($pesan, $kode) => [$aksi->firstWhere('kode', $kode)['label'] => $pesan]);

        // Polda menangani tiketnya sendiri; sebut satu langkah yang masih kurang sebelum masuk validasi Mabes.
        // Setelah diteruskan lewat link, Polda hanya menunggu dan memvalidasi; petunjuknya ada di kartu Giliran.
        $tautanAktif = $tiket->disposisi->filter->aktif()->values();
        $diteruskan = $tautanAktif->isNotEmpty();
        $petunjukPolda = null;
        if ($bisaDiajukan && ! $diteruskan && $tiket->satuanTujuan->jenis === 'polda' && $punya(Hak::TiketBukti)) {
            $kurang = $tiket->bukti->contains('tahap', 'respons') ? $this->tiket->kurangUntukValidasi($tiket, true) : 'Unggah bukti respons awal.';
            $kurang = str_replace(
                ['Unggah bukti penyelesaian lengkap dengan berkas dan tindakan.', TiketService::HASIL_CEK_BELUM],
                ['Unggah bukti penyelesaian (foto/berkas dan jenis tindakan).', 'Catat hasil cek Benar atau Hoaks.'], $kurang ?? '');
            $petunjukPolda = $kurang === '' ? null : $kurang.' Tiket otomatis masuk Validasi oleh Mabes.';
        }
        if ($status === StatusTiket::Dikembalikan && ! $diteruskan && $tiket->satuanTujuan->jenis === 'polda' && $punya(Hak::TiketBukti)) {
            $petunjukPolda = 'Ganti foto/tautan yang salah atau unggah bukti baru, lalu tekan "Kirim ulang ke pemeriksa".';
        }

        $bolehDisposisi = ($status !== StatusTiket::Baru && ! $status->selesai()) && $punya(Hak::TiketDisposisi);
        $penerimaPilihan = $punya(Hak::TiketDisposisi)
            ? Satuan::query()->denganTurunan($tiket->satuanTujuan)->where('aktif', true)
                ->when($request->user()->operatorPolda(), fn ($q) => $q->where(fn ($w) => $w
                    ->where(fn ($polres) => $polres->whereIn('jenis', TiketService::JENIS_POLRES)->where('parent_id', $tiket->satuan_tujuan_id))
                    ->orWhere('jenis', Satuan::INSTANSI)))
                ->with('kontak')->orderBy('path')->get(['id', 'nama', 'telepon', 'jenis'])
            : collect();

        return view('tiket.show', [
            'tiket' => $tiket,
            'lembar' => $bolehDisposisi ? $this->lembarDisposisi($request, $tiket, $penerimaPilihan) : null,
            'petunjukPolda' => $petunjukPolda,
            'penerimaTautan' => $tiket->satuanTujuan->jenis === 'polda' && $bisaDiajukan ? $tautanAktif->map->penerima()->join(', ') : null,
            'buktiLengkap' => $tiket->bukti()->penyelesaianLengkap()->exists(),
            // Tiket yang diteruskan lewat link baru masuk Validasi setelah semua penerima link selesai.
            'penerimaLinkBelum' => $diteruskan ? $this->tiket->penerimaBelumSelesai($tiket) : null,
            // Setelah ada bukti penyelesaian, aturan perluValidasiMabes yang menentukan. Sebelumnya: Polda yang menangani
            // sendiri (tanpa link) akan divalidasi Mabes.
            'validatorMabes' => $tiket->satuanTujuan->jenis === 'polda' && ($tiket->bukti->contains('tahap', 'penyelesaian')
                ? $this->tiket->perluValidasiMabes($tiket)
                : ! $diteruskan && $tiket->pic_pengguna_id === null),
            'penutup' => $tiket->ditutup_oleh ? \App\Models\Pengguna::find($tiket->ditutup_oleh)?->nama : null,
            'validasiMabes' => $status === StatusTiket::MenungguValidasi && $tiket->satuanTujuan->jenis === 'polda' && $this->tiket->perluValidasiMabes($tiket),
            // Saat menunggu validasi, bukti tidak lagi diunggah dari halaman ini; validator yang bertindak.
            'bolehBukti' => ! $status->selesai() && $status !== StatusTiket::MenungguValidasi && $this->tiket->bolehUnggahBukti($tiket, $request->user()),
            'bolehPenyelesaian' => ! $status->selesai() && $tiket->bukti->contains('tahap', 'respons')
                && $this->tiket->bolehUnggahBukti($tiket, $request->user(), 'penyelesaian'),
            // Sebelum ditutup, poin dihitung ulang dari bukti dan belum masuk KPI.
            'poin' => [
                'respons' => $tiket->poin_respons ?? app(\App\Services\Tiket\PoinRespons::class)->hitung($tiket),
                'penyelesaian' => $status === StatusTiket::Tertangani ? $tiket->poin_penyelesaian : app(\App\Services\Tiket\PoinRespons::class)->penyelesaian($tiket),
            ],
            'bolehDisposisi' => $bolehDisposisi,
            // Tiket hasil cek hoaks: Humas membuat e-flyer langsung di tab E-flyer, tanpa pindah halaman.
            'flyer' => app(\App\Services\Hoaks\FlyerHoaks::class)->editor($request->user(), $tiket),
            'penerimaPilihan' => $penerimaPilihan,
            'bolehHasilCek' => $punya(Hak::TiketHasilCek) && $this->tiket->tahapBisaCatatHasilCek($tiket),
            'satuanAlih' => ! $status->selesai() && $punya(Hak::TiketBuat)
                ? $this->cakupan->satuan($request->user())->where('aktif', true)->whereIn('jenis', TiketService::JENIS_TUJUAN)->whereKeyNot($tiket->satuan_tujuan_id)->orderBy('nama')->get(['id', 'nama'])
                : collect(),
            // Salah wilayah: Polda mengembalikan ke Mabes; Polres (lewat link) menyatakan bukan wilayahnya.
            'bolehMintaAlih' => $bolehMintaAlih = ! $status->selesai() && $status !== StatusTiket::Baru && $tiket->minta_alih_pada === null && $this->tiket->bolehMintaAlih($request->user(), $tiket),
            'poldaUsul' => $bolehMintaAlih
                ? Satuan::query()->where('aktif', true)->where('jenis', 'polda')->whereKeyNot($tiket->satuan_tujuan_id)->orderBy('nama')->get(['id', 'nama'])
                : collect(),
            'polresSalahWilayah' => $tiket->disposisi->whereNull('dicabut_pada')
                ->map(fn ($d) => ['disposisi' => $d, 'hasil' => $tiket->hasilCek->where('disposisi_id', $d->id)->sortByDesc('waktu')->first()])
                ->filter(fn (array $p) => $p['hasil']?->hasil === 'salah_wilayah')->values(),
            'bolehKembalikanKePolda' => $this->tiket->bolehKembalikanKePolda($request->user(), $tiket),
            'aksi' => $aksi->reject(fn ($item) => $terhalang->has($item['label']))->values(),
            'terhalang' => $terhalang,
            'penerimaBelum' => $bisaDiajukan ? $this->tiket->penerimaBelumSelesai($tiket) : collect(),
            'bolehKomentar' => ! $status->selesai() && $punya(Hak::TiketKomentar),
            'langkah' => $tiket->langkah(),
            'bolehTautanPantau' => $punya(Hak::TiketBuat),
            'sentimen' => $this->sentimenSebelumSesudah($tiket),
            'durasiMenit' => intdiv(app(PoinRespons::class)->durasiDetik($tiket), 60),
            'poinEstimasi' => ($status === StatusTiket::Baru || $status->selesai()) ? null : app(PoinRespons::class)->estimasi($tiket),
        ]);
    }

    /** Bahan lembar disposisi: saran (autonomus atau cadangan), pilihan penerima, dan perintah. */
    private function lembarDisposisi(Request $request, Tiket $tiket, $penerimaPilihan): array
    {
        $hoaks = $tiket->hasilCekTerakhir?->hasil === 'hoax'
            && ! $tiket->disposisi->whereNull('dicabut_pada')->contains(fn ($d) => in_array($d->bagian, ['Bidhumas', 'Sihumas'], true));
        $saran = app(SaranDisposisi::class)->untuk($tiket, $hoaks);

        $boleh = $penerimaPilihan->keyBy('id');
        if ($request->user()->operatorPolda() && $tiket->satuanTujuan->jenis === 'polda') {
            $boleh->put($tiket->satuanTujuan->id, $tiket->satuanTujuan);
        }
        $semua = $boleh->flatMap(fn ($s) => $s->id === $tiket->satuan_tujuan_id && $s->jenis === 'polda'
            ? collect(array_keys(config('fungsi.bagian')))->map(fn ($k) => ['nilai' => "{$s->id}:{$k}", 'label' => "{$k}, {$s->nama}"])
            : [['nilai' => "{$s->id}:", 'label' => $s->nama.($s->telepon ? ' · '.$s->telepon : ' · telepon belum diisi')]])->values();

        $daftar = config('fungsi.bagian');
        $disarankan = collect($saran['penerima'])->filter(fn ($p) => $boleh->has($p['satuan_id']))->map(function ($p) use ($boleh, $daftar) {
            $satuan = $boleh[$p['satuan_id']];
            $kunci = $p['bagian'] === null ? null : (isset($daftar[$p['bagian']]) ? $p['bagian'] : (array_search($p['bagian'], $daftar, true) ?: null));

            return ['nilai' => "{$satuan->id}:".($kunci ?? ''), 'label' => ($kunci ? DisposisiService::namaBagian($kunci, $satuan).', ' : '').$satuan->nama];
        })->unique('nilai')->values();

        if (! $hoaks && $tiket->saran_disposisi_pada === null && $tiket->satuanTujuan->jenis === 'polda'
            && Cache::add("saran-disposisi:{$tiket->id}", 1, 600)) {
            BuatSaranDisposisi::dispatchAfterResponse($tiket->id);
        }

        return ['hoaks' => $hoaks, 'sumber' => $saran['sumber'], 'disarankan' => $disarankan->all(),
            'pilihan' => $semua->all(), 'perintah' => $saran['perintah']];
    }

    public function unduhLaporanIsu(Request $request, int $id)
    {
        $isu = $this->cakupan->isu($request->user())->whereKey($id);

        return $this->pdfIsu($isu, 'laporan-isu-'.$id.'.pdf', 'isu nomor AL-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT));
    }

    /** Paling banyak isu dalam satu PDF gabungan; lebih dari itu pakai Excel. */
    public const BATAS_PDF_ISU = 50;

    /** Laporan PDF untuk satu atau banyak isu (terpilih, atau sesuai filter halaman Isu), dalam satu template dinas. */
    private function pdfIsu(Builder $query, string $nama, string $keterangan)
    {
        $total = (clone $query)->reorder()->count();
        abort_if($total === 0, 404);
        $daftar = $query->with(['kataKunci', 'kejadian', 'satuanWilayah:id,nama', 'sumberLevel' => fn ($s) => $s->select('sumber_konten.*'),
            'sumber' => fn ($s) => $s->select('sumber_konten.*')->orderByDesc('diambil_pada')])->limit(self::BATAS_PDF_ISU)->get();

        return Pdf::loadView('isu.laporan-pdf', [
            'daftar' => $daftar,
            'total' => $total,
            'keterangan' => $keterangan,
            'batas' => $daftar->count() === 1 ? 30 : 10,
        ])->setPaper('a4')->download($nama)->header('Cache-Control', 'private, no-store');
    }

    /** Bila ada isu yang dicentang (id[]=1&id[]=2 atau id=1,2), ekspor hanya isu itu, tetap di dalam filter dan cakupan. */
    private function isuTerpilih(Request $request, Builder $query): array
    {
        $id = $request->query('id');
        $id = collect(is_array($id) ? $id : explode(',', is_string($id) ? $id : ''))
            ->filter(fn ($v) => is_string($v) && ctype_digit($v))->map(fn ($v) => (int) $v)->unique()->take(500)->values();

        return [$id->isEmpty() ? $query : $query->whereIn('isu.id', $id->all()), $id->count()];
    }

    public function unduhLaporanTiket(Request $request, int $id)
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)
            ->with(['satuanTujuan', 'pic', 'isu.sumber', 'hasilCek', 'statusLog', 'perintah', 'disposisi.satuan', 'disposisi.bukti', 'disposisi.anak', 'bukti.disposisi.satuan'])
            ->firstOrFail();

        // Foto bukti dan capture disematkan (diperkecil) supaya PDF mandiri; video dan dokumen hanya dicatat sebagai berkas.
        $galeri = app(\App\Services\Laporan\LaporanAduan::class);
        $foto = $tiket->bukti->filter(fn ($b) => ! in_array($b->jenis, ['video', 'dokumen'], true))
            ->mapWithKeys(fn ($b) => [$b->id => $galeri->gambarBerkas($b->berkas_path)])->filter();

        return Pdf::loadView('tiket.laporan-pdf', [
            'tiket' => $tiket,
            'foto' => $foto,
            'capture' => $galeri->gambarBerkas($tiket->capture_path),
            'sentimen' => $this->sentimenSebelumSesudah($tiket),
        ])
            ->setPaper('a4')
            ->download('laporan-tiket-'.$tiket->id.'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Sentimen konten isu sebelum dan sesudah tiket dibuat. Null bila salah satu sisi belum punya data.
     *
     * @return array{sebelum: array<string, int>, sesudah: array<string, int>}|null
     */
    private function sentimenSebelumSesudah(Tiket $tiket): ?array
    {
        if (! $tiket->isu_id) {
            return null;
        }

        $konten = SumberKonten::query()
            ->whereIn('id', Mention::query()->where('isu_id', $tiket->isu_id)->select('sumber_konten_id'))
            ->whereIn('sentimen', ['positif', 'netral', 'negatif'])
            ->get(['sentimen', 'diambil_pada']);

        $sebelum = $konten->filter(fn (SumberKonten $item) => $item->diambil_pada < $tiket->created_at);
        $sesudah = $konten->filter(fn (SumberKonten $item) => $item->diambil_pada >= $tiket->created_at);

        if ($sebelum->isEmpty() || $sesudah->isEmpty()) {
            return null;
        }

        return ['sebelum' => $this->persenSentimen($sebelum), 'sesudah' => $this->persenSentimen($sesudah)];
    }

    /**
     * @return array<string, int>
     */
    private function persenSentimen(Collection $konten): array
    {
        // Lain (bukan soal Polri) tidak ikut penyebut; jumlah = banyaknya konten yang dinilai.
        $dinilai = $konten->whereIn('sentimen', ['positif', 'netral', 'negatif']);
        $jumlah = $dinilai->count();
        $hitung = fn (string $kunci) => $jumlah === 0 ? 0 : (int) round($dinilai->where('sentimen', $kunci)->count() / $jumlah * 100);

        return ['jumlah' => $jumlah, 'positif' => $hitung('positif'), 'netral' => $hitung('netral'), 'negatif' => $hitung('negatif')];
    }

    /**
     * Berkas bukti foto atau video. Hanya untuk tiket yang masuk cakupan pengguna (sama dengan tiketShow).
     */
    public function buktiBerkas(Request $request, int $id, int $bukti)
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        $berkas = $tiket->bukti()->whereKey($bukti)->whereNotNull('berkas_path')->firstOrFail();

        abort_unless(Storage::disk(config('filesystems.default'))->exists($berkas->berkas_path), 404);

        // Dokumen selalu diunduh, tidak ditampilkan di asal situs ini.
        return Storage::disk(config('filesystems.default'))->response($berkas->berkas_path, 'bukti-'.$berkas->id.'.'.pathinfo($berkas->berkas_path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ], $berkas->jenis === 'dokumen' ? 'attachment' : 'inline');
    }

    public function ubahStatus(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        $jangkar = 'tkCatatan-'.preg_replace('/[^a-z_]/', '', $request->teks('ke'));
        $data = $this->validasiTiket($request, $id, $jangkar, [
            'ke' => ['required', Rule::in(array_column(StatusTiket::cases(), 'value'))],
            'catatan' => ['nullable', 'string', 'max:500'],
            'induk_nomor' => ['nullable', 'string', 'max:40'],
        ]);

        // Tiket induk dicari dalam cakupan pengguna supaya nomor di luar cakupan tidak bisa ditebak.
        $induk = ($data['ke'] === StatusTiket::Duplikat->value && filled($data['induk_nomor'] ?? null))
            ? $this->cakupan->tiket($request->user())->where('nomor', trim($data['induk_nomor']))->first()
            : null;

        if ($data['ke'] === StatusTiket::Duplikat->value && ! $induk) {
            return $this->galatTiket($id, $jangkar, 'induk_nomor', 'Nomor tiket induk tidak ditemukan dalam wilayah Anda.');
        }

        try {
            $this->tiket->ubahStatus($tiket, $request->user(), StatusTiket::from($data['ke']), $data['catatan'] ?? null, $induk?->id);
        } catch (AuthorizationException|DomainException $e) {
            return $this->galatTiket($id, $jangkar, 'aksi', $e->getMessage());
        }

        return redirect('/tiket/'.$tiket->id)->with('status', 'Status tiket diperbarui.');
    }

    /**
     * Tindakan status yang boleh dilakukan aktor pada tiket ini, sesuai transisi di StatusTiket.
     *
     * @return Collection<int, array{kode: string, label: string, butuh_catatan: bool, utama: bool}>
     */
    private function aksiTersedia(Pengguna $aktor, Tiket $tiket): Collection
    {
        $hak = $this->tiket->hakUntuk($aktor, $tiket);
        // Pelaksana tiket tidak diberi tombol validasi yang pasti ditolak (lihat pastikanValidatorBukanPelaksana).
        $pelaksana = in_array($tiket->status, [StatusTiket::MenungguValidasi, StatusTiket::Dikembalikan], true)
            && ! $this->tiket->bukanPelaksana($tiket, $aktor);
        $tutupPenolakan = $this->tiket->bolehTutupKarenaPenolakan($aktor);

        return collect($tiket->status->transisi())
            ->filter(fn (Hak $perlu, string $kode) => in_array($perlu->value, $hak, true) && ! ($pelaksana && $perlu === Hak::TiketValidasi)
                && $kode !== StatusTiket::ButuhInfo->value // "Minta informasi tambahan" tidak ditawarkan di web; status lama tetap bisa dilanjutkan
                && ($tutupPenolakan || ! in_array($kode, [StatusTiket::Ditolak->value, StatusTiket::Duplikat->value], true)))
            ->map(function (Hak $perlu, string $kode) use ($tiket) {
                $tujuan = StatusTiket::from($kode);

                return [
                    'kode' => $kode,
                    'label' => match ($tujuan) {
                        StatusTiket::Terkirim => 'Kirim tiket ke satuan',
                        StatusTiket::Tertangani => 'Setujui dan tutup tiket',
                        StatusTiket::Dikembalikan => 'Kembalikan ke penanganan',
                        StatusTiket::DalamPenanganan => $tiket->status === StatusTiket::Tertangani ? 'Buka kembali' : ($tiket->status === StatusTiket::ButuhInfo ? 'Informasi diterima, lanjutkan' : 'Mulai penanganan'),
                        StatusTiket::KonfirmasiLapangan => 'Minta konfirmasi lapangan',
                        StatusTiket::MenungguValidasi => $tiket->status === StatusTiket::Dikembalikan ? 'Kirim ulang ke pemeriksa' : 'Ajukan validasi',
                        StatusTiket::ButuhInfo => 'Minta informasi tambahan',
                        StatusTiket::Ditolak => 'Tolak tiket',
                        StatusTiket::Duplikat => 'Tandai duplikat',
                        default => $tujuan->label(),
                    },
                    'butuh_catatan' => in_array($tujuan, [StatusTiket::Dikembalikan, StatusTiket::ButuhInfo, StatusTiket::Ditolak, StatusTiket::Duplikat], true) || $tiket->status === StatusTiket::Tertangani,
                    'utama' => $tujuan === StatusTiket::Tertangani,
                ];
            })
            ->values();
    }

    public function komentar(Request $request, int $id): RedirectResponse
    {
        $data = $this->validasiTiket($request, $id, 'tkKomentar', ['isi' => ['required', 'string', 'max:5000']]);

        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        try {
            $this->tiket->komentar($tiket, $request->user(), $data['isi']);
        } catch (DomainException $e) {
            return $this->galatTiket($id, 'tkKomentar', 'isi', $e->getMessage());
        }

        return redirect("/tiket/{$id}")->with('status', 'Komentar terkirim.');
    }

    /** Bukti dari web: berkas foto atau video, atau tautan publikasi . */
    public function tambahBukti(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        $tahapMasuk = $request->input('tahap', 'respons');
        abort_unless($this->tiket->bolehUnggahBukti($tiket, $request->user(), is_string($tahapMasuk) ? $tahapMasuk : 'respons'), 403);

        TiketService::normalisasiBerkas($request);
        $aturan = [
            'tahap' => ['nullable', Rule::in(['respons', 'penyelesaian'])],
            'postingan' => ['required', 'array', 'min:1', 'max:10'],
            'postingan.*' => ['array'],
            'postingan.*.tautan' => ['nullable', 'url:http,https', 'max:2048'],
            'postingan.*.berkas' => ['nullable', 'array'],
            'postingan.*.berkas.*' => TiketService::ATURAN_BERKAS,
            'tindakan' => ['nullable', Rule::in(array_keys(config('ews.jenis_tindakan')))],
            'komentar' => ['nullable', 'string', 'max:1000'],
        ];
        $data = $request->validate($aturan);
        $tahap = $data['tahap'] ?? 'respons';
        $tindakan = $tahap === 'penyelesaian' ? ($data['tindakan'] ?? null) : null;
        $postingan = [];
        $jumlahBerkas = 0;
        foreach ($data['postingan'] as $index => $item) {
            $berkas = $request->file("postingan.{$index}.berkas", []) ?? [];
            $tautan = trim((string) ($item['tautan'] ?? '')) ?: null;
            $jumlahBerkas += count($berkas);
            $postingan[] = ['tautan' => $tautan, 'berkas' => $berkas];
        }
        $galat = [];
        if ($jumlahBerkas > (int) config('ews.maks_berkas_unggah')) {
            $galat['postingan'] = 'Maksimal '.config('ews.maks_berkas_unggah').' berkas untuk semua postingan.';
        }
        $adaIsi = collect($postingan)->contains(fn ($item) => $item['tautan'] || $item['berkas'] !== []);
        if (($tahap === 'penyelesaian' && collect($postingan)->contains(fn ($item) => $item['berkas'] === []))
            || ($tahap === 'respons' && ! $adaIsi)) {
            $galat['postingan'] = $tahap === 'penyelesaian'
                ? 'Setiap postingan pada tahap penyelesaian wajib memiliki minimal satu foto/berkas. Tautan boleh dikosongkan.'
                : 'Tambahkan minimal satu foto/berkas atau tautan pada salah satu postingan.';
        }
        if ($tahap === 'penyelesaian' && blank($tindakan)) {
            $galat['tindakan'] = 'Tindakan wajib diisi bila tahap berisi penyelesaian.';
        }
        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        try {
            $this->tiket->unggahPerPostingan($tiket, $request->user(), $postingan, $tahap, [
                'tindakan' => $tindakan,
                'komentar' => $data['komentar'] ?? null,
            ]);
        } catch (DomainException $e) {
            return back()->withErrors(['aksi' => $e->getMessage()])->with('tab_bukti', true);
        }

        // Pesan mengikuti status sesudah unggah: yang sudah diajukan tidak lagi disuruh mengunggah penyelesaian.
        $diajukan = $tiket->refresh()->status === StatusTiket::MenungguValidasi;

        // tab_bukti: halaman dibuka lagi di tab Unggah bukti, tidak lompat ke Disposisi.
        return redirect("/tiket/{$id}")->with('tab_bukti', true)->with('status', match (true) {
            $tahap === 'penyelesaian' && $diajukan => 'Bukti penyelesaian tersimpan. Tiket diajukan ke validasi.',
            $tahap === 'penyelesaian' => trim('Bukti penyelesaian tersimpan. '.($this->tiket->kurangUntukValidasi($tiket, true) ?? '')),
            $diajukan => 'Bukti respons tersimpan.',
            default => 'Bukti respons tersimpan. Segera lakukan tindakan kepolisian, publikasikan, lalu unggah bukti penyelesaian.',
        });
    }

    /** Pengunggah memperbaiki tautan buktinya; galat tampil sebagai pesan biasa, bukan 500. */
    public function perbaikiTautanBukti(Request $request, int $id, int $bukti): RedirectResponse
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        $data = $request->validate(['tautan' => ['required', 'url:http,https', 'max:2048']]);

        try {
            $this->tiket->perbaikiTautan($tiket, $request->user(), TiketBukti::query()->where('tiket_id', $tiket->id)->findOrFail($bukti), $data['tautan']);
        } catch (DomainException|\Illuminate\Auth\Access\AuthorizationException $e) {
            return redirect("/tiket/{$id}")->withErrors(['aksi' => $e->getMessage()])->with('tab_bukti', true);
        }

        return redirect("/tiket/{$id}")->with('tab_bukti', true)->with('status', 'Tautan bukti sudah diperbaiki.');
    }

    public function gantiBerkasBukti(Request $request, int $id, int $bukti): RedirectResponse
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        $data = $request->validate(['berkas' => ['required', ...TiketService::ATURAN_BERKAS]]);

        try {
            $this->tiket->gantiBerkas($tiket, $request->user(), TiketBukti::query()->where('tiket_id', $tiket->id)->findOrFail($bukti), $data['berkas']);
        } catch (DomainException|\Illuminate\Auth\Access\AuthorizationException $e) {
            return redirect("/tiket/{$id}")->withErrors(['aksi' => $e->getMessage()])->with('tab_bukti', true);
        }

        return redirect("/tiket/{$id}")->with('tab_bukti', true)->with('status', 'Foto bukti sudah diganti.');
    }

    public function hapusBerkasBukti(Request $request, int $id, int $bukti): RedirectResponse
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();

        try {
            $this->tiket->hapusBerkas($tiket, $request->user(), TiketBukti::query()->where('tiket_id', $tiket->id)->findOrFail($bukti));
        } catch (DomainException|\Illuminate\Auth\Access\AuthorizationException $e) {
            return redirect("/tiket/{$id}")->withErrors(['aksi' => $e->getMessage()])->with('tab_bukti', true);
        }

        return redirect("/tiket/{$id}")->with('tab_bukti', true)->with('status', 'Foto bukti sudah dihapus.');
    }

    /**
     * Galat formulir tiket kembali ke bidangnya (jangkar #id) di halaman tiket. Bukan back(): gambar di
     * halaman tiket ikut tercatat sebagai URL sebelumnya.
     */
    private function validasiTiket(Request $request, int $id, string $jangkar, array $aturan, string $kantong = 'default', array $nama = []): array
    {
        try {
            return $request->validateWithBag($kantong, $aturan, [], $nama);
        } catch (ValidationException $e) {
            throw $e->redirectTo("/tiket/{$id}#{$jangkar}");
        }
    }

    private function galatTiket(int $id, string $jangkar, string $kunci, string $pesan): RedirectResponse
    {
        return redirect("/tiket/{$id}#{$jangkar}")->withErrors([$kunci => $pesan])->withInput();
    }

    public function captureTiket(Request $request, int $id)
    {
        return LinkPenangananController::berkasCapture($this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail());
    }

    /** Draf klarifikasi dari autonomus. Hanya ditampilkan untuk diperiksa; tidak disimpan dan tidak diterbitkan. */
    public function drafKlarifikasi(Request $request, int $id, PengaturanAi $pengaturan, KlasifikasiAi $ai): RedirectResponse
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->with(['satuanTujuan', 'isu.sumber'])->firstOrFail();
        abort_unless($this->tiket->bolehUnggahBukti($tiket, $request->user()), 403);

        // Bukan galat aksi: draf autonomus hanya bantuan. Petunjuk konfigurasi hanya untuk yang bisa mengaturnya.
        $kembali = redirect("/tiket/{$id}#tk-draf");
        $konfigurasi = $pengaturan->aktif();
        if ($konfigurasi === null) {
            return $kembali->with('draf_info', $request->user()->punyaHak(Hak::AdminKonfigurasi)
                ? 'Autonomus belum diaktifkan. Atur di Sistem › Autonomus, lalu coba lagi.'
                : 'Draf autonomus belum tersedia; tulis manual.');
        }

        $draf = $ai->drafKlarifikasi($konfigurasi, $tiket->satuanTujuan->nama, $tiket->isu?->ringkasan ?: $tiket->ringkasan,
            (string) $tiket->isu?->sumber->take(5)->pluck('teks')->implode("\n"));

        return $draf === null
            ? $kembali->with('draf_info', 'Draf autonomus gagal dibuat. Coba lagi atau tulis manual.')
            : $kembali->with('draf', $draf);
    }

    public function catatHasilCek(Request $request, int $id): RedirectResponse
    {
        // Kantong galat sendiri: form "Ubah satuan penerima" di halaman yang sama juga punya bidang "alasan".
        // Catatan wajib untuk semua hasil hanya di web; form link dan API sengaja tetap memakai HasilCek::WAJIB_ALASAN.
        $data = $this->validasiTiket($request, $id, 'tkAlasanCek', [
            'hasil' => ['required', Rule::in(array_keys(HasilCek::LABEL))],
            'alasan' => ['required', 'string', 'max:1000'],
        ], 'hasilCek', ['alasan' => 'catatan hasil cek']);
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        try {
            $this->tiket->catatHasilCek($tiket, $request->user(), $data['hasil'], $data['alasan']);
        } catch (DomainException $e) {
            // withInput: catatan yang sudah diketik tidak hilang saat hasil ditolak (mis. Hoaks tanpa bukti).
            return back()->withErrors(['aksi' => $e->getMessage()])->withInput();
        }

        return redirect("/tiket/{$id}")->with('status', 'Hasil cek tercatat.');
    }

    public function alihkanTiket(Request $request, int $id): RedirectResponse
    {
        $data = $this->validasiTiket($request, $id, 'tkAlihSatuan', [
            'satuan_tujuan_id' => ['required', 'integer', 'exists:satuan,id'],
            'alasan' => ['required', 'string', 'max:1000'],
        ]);
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();

        try {
            $this->tiket->alihkan($tiket, $request->user(), Satuan::findOrFail($data['satuan_tujuan_id']), $data['alasan']);
        } catch (DomainException $e) {
            return $this->galatTiket($id, 'tkAlihSatuan', 'alihkan', $e->getMessage());
        }

        return redirect("/tiket/{$id}")->with('status', 'Tiket dialihkan.');
    }

    /** Polda: tiket bukan wilayahnya, kembalikan ke Mabes (boleh dengan usulan Polda). */
    public function mintaAlihTiket(Request $request, int $id): RedirectResponse
    {
        $data = $this->validasiTiket($request, $id, 'tkMintaAlih', [
            'usul_satuan_id' => ['nullable', 'integer', 'exists:satuan,id'],
            'alasan_alih' => ['required', 'string', 'max:1000'],
        ]);
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();

        try {
            $this->tiket->mintaAlih($tiket, $request->user(), isset($data['usul_satuan_id']) ? Satuan::find($data['usul_satuan_id']) : null, $data['alasan_alih']);
        } catch (DomainException $e) {
            return $this->galatTiket($id, 'tkMintaAlih', 'minta_alih', $e->getMessage());
        }

        return redirect("/tiket/{$id}")->with('status', 'Tiket dikembalikan ke Mabes. Mabes akan mengalihkan ke Polda yang benar.');
    }

    /** Polres: tolak tiket yang bukan wilayahnya; tiket kembali ke Polda pengirim. */
    public function kembalikanKePolda(Request $request, int $id): RedirectResponse
    {
        $data = $this->validasiTiket($request, $id, 'tkKembalikanPolda', ['alasan_kembali' => ['required', 'string', 'max:1000']]);
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();

        try {
            $this->tiket->kembalikanKePolda($tiket, $request->user(), $data['alasan_kembali']);
        } catch (DomainException $e) {
            return $this->galatTiket($id, 'tkKembalikanPolda', 'kembalikan_polda', $e->getMessage());
        }

        return redirect('/tiket')->with('status', 'Tiket ditolak dan dikembalikan ke Polda pengirim.');
    }

    /** Mabes: tetapkan tiket tetap di Polda tujuan. */
    public function tolakMintaAlihTiket(Request $request, int $id): RedirectResponse
    {
        $data = $this->validasiTiket($request, $id, 'tkTolakAlih', ['catatan_tolak' => ['required', 'string', 'max:1000']]);
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();

        try {
            $this->tiket->tolakMintaAlih($tiket, $request->user(), $data['catatan_tolak']);
        } catch (DomainException $e) {
            return $this->galatTiket($id, 'tkTolakAlih', 'tolak_alih', $e->getMessage());
        }

        return redirect("/tiket/{$id}")->with('status', 'Tiket tetap di Polda tujuan. Polda sudah diberi tahu.');
    }

    public function eksporTiket(Request $request, \App\Services\Ekspor\EksporExcel $ekspor)
    {
        $filter = $this->filterTiket($request);
        $query = $this->queryTiket($this->queryDasarTiket($request, $filter), $filter);

        return response($ekspor->tiket($request->user(), $query), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="sas-tiket-'.now(\App\Support\Zona::nama())->format('Ymd-His').'.xlsx"',
        ]);
    }

    public function eksporIsu(Request $request, \App\Services\Ekspor\EksporExcel $ekspor)
    {
        [$query] = $this->isuTerpilih($request, $this->queryIsu($request, $this->filterIsu($request)));

        return response($ekspor->isu($request->user(), $query), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="sas-isu-'.now(\App\Support\Zona::nama())->format('Ymd-His').'.xlsx"',
        ]);
    }

    public function eksporIsuPdf(Request $request)
    {
        [$query, $dipilih] = $this->isuTerpilih($request, $this->queryIsu($request, $this->filterIsu($request)));
        // Filter tanpa hasil: kembali dengan pesan, bukan halaman 404. Id yang dicentang di luar cakupan tetap 404.
        if (! $dipilih && ! (clone $query)->reorder()->exists()) {
            return back(fallback: '/isu')->with('galat', 'Tidak ada data yang cocok dengan filter ini, jadi tidak ada yang diunduh.');
        }

        return $this->pdfIsu($query, 'sas-isu-'.now(\App\Support\Zona::nama())->format('Ymd-His').'.pdf',
            $dipilih ? 'data yang dipilih di halaman Daftar sumber data' : 'data sesuai filter halaman Daftar sumber data');
    }

    public function isuIndex(Request $request)
    {
        $filter = $this->filterIsu($request);
        $dasar = $this->queryIsu($request, $filter);
        $isu = (clone $dasar)->with(['kataKunci:id,topik', 'sumber' => function (\Illuminate\Database\Eloquent\Relations\BelongsToMany $s) use ($filter) {
            $s->select('sumber_konten.id', 'platform', 'sentimen')
                ->when($filter['platform'] ?? null, fn ($q, $v) => $q->whereIn('platform', $v))
                ->tap(fn ($q) => $this->saringWaktuIsu($q, $filter));
        }, 'sumberLevel' => fn ($s) => $s->select('sumber_konten.*')]);
        $halaman = $isu->paginate(20)->withQueryString();
        // Tombol "Lihat alert" hanya untuk yang punya menu Antrean alert; yang lain diarahkan ke tiket isu itu.
        $tiketPerIsu = $this->cakupan->tiket($request->user())->whereIn('isu_id', $halaman->pluck('id'))->orderBy('id')->pluck('id', 'isu_id');

        return view('isu.index', [
            'tiketPerIsu' => $tiketPerIsu,
            'scrapNow' => $request->user()->punyaHak(Hak::PengambilanManual) ? [
                'aktif' => config('ews.sumber.driver') === 'apify',
                'menunggu' => app(\App\Services\Ingesti\PenarikanSegera::class)->sibuk(),
            ] : null,
            'isu' => $halaman,
            // Hitungan chip level tidak ikut tersaring level yang sedang dipilih, supaya angka chip lain tidak menjadi 0.
            'perLevel' => $this->queryIsu($request, ['level' => null] + $filter)->negatif()->reorder()->select([])->selectRaw('level, count(*) as jumlah')->groupBy('level')->pluck('jumlah', 'level'),
            'filter' => $filter,
            'exportQuery' => http_build_query(array_filter(\App\Support\Pilihan::kueri($filter), fn ($value, $key) => $value !== null && ! ($key === 'urut' && $value === 'level'), ARRAY_FILTER_USE_BOTH)),
            'topikSummary' => (clone $dasar)->reorder()->select([])->leftJoin('kata_kunci', 'isu.kata_kunci_id', '=', 'kata_kunci.id')->selectRaw("COALESCE(kata_kunci.topik, 'Tanpa topik') as topik, count(isu.id) as jumlah")->groupByRaw("COALESCE(kata_kunci.topik, 'Tanpa topik')")->orderByDesc('jumlah')->limit(6)->pluck('jumlah', 'topik'),
            'platformSummary' => (clone $dasar)->reorder()->select([])
                ->join('mention', 'mention.isu_id', '=', 'isu.id')
                ->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
                ->when($filter['platform'], fn (Builder $q, $v) => $q->whereIn('sumber_konten.platform', $v))
                ->tap(fn ($q) => $this->saringWaktuIsu($q, $filter))
                ->selectRaw('sumber_konten.platform, count(*) as jumlah')->groupBy('sumber_konten.platform')->pluck('jumlah', 'platform')->pipe(fn ($c) => collect(\App\Enums\Platform::urutkan($c))),
            'topikOptions' => \App\Models\KataKunci::query()->whereIn('id', (clone $this->cakupan->isu($request->user()))->whereNotNull('kata_kunci_id')->select('kata_kunci_id'))->orderBy('topik')->distinct()->pluck('topik')->filter(),
            'wilayahFilter' => app(\App\Services\Wilayah\FilterWilayah::class)->siapkan($request->user(), $filter['polda'], $filter['wilayah']),
        ]);
    }

    /** Batas waktu postingan: jendela Dari/Sampai (jam setempat pengguna) bila diisi, kalau tidak pilihan rentang. */
    private function saringWaktuIsu($q, array $filter, string $kolom = 'sumber_konten.created_at'): void
    {
        $dari = $filter['dari'] ?? null;
        $sampai = $filter['sampai'] ?? null;
        if ($dari || $sampai) {
            $utc = fn (string $w) => \Illuminate\Support\Carbon::parse($w, \App\Support\Zona::nama())->utc();
            $q->when($dari, fn ($w, $v) => $w->where($kolom, '>=', $utc($v)))
                // Sampai menit yang dipilih, termasuk detik-detiknya.
                ->when($sampai, fn ($w, $v) => $w->where($kolom, '<', $utc($v)->addMinute()));
        } elseif ($filter['rentang'] ?? null) {
            Rentang::saring($q, $kolom, $filter['rentang']);
        }
    }

    private function filterIsu(Request $request): array
    {
        $scalar = static fn ($value): ?string => is_string($value) || is_int($value) ? trim((string) $value) : null;
        $topik = $scalar($request->query('topik'));
        $kata = $scalar($request->query('kata'));
        $level = $scalar($request->query('level'));
        $polda = $scalar($request->query('polda'));
        $wilayah = $scalar($request->query('wilayah'));
        $rentang = $scalar($request->query('rentang'));
        $urut = $scalar($request->query('urut'));
        $waktu = static fn ($nilai): ?string => is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $nilai) && strtotime($nilai) !== false ? $nilai : null;

        return [
            'topik' => $topik !== '' && strlen($topik ?? '') <= 100 ? $topik : null,
            'kata' => $kata !== '' && strlen($kata ?? '') <= 100 ? $kata : null,
            'level' => in_array($level, ['rendah', 'sedang', 'tinggi', 'kritis'], true) ? $level : null,
            // Facebook memuat grupnya (grup tidak punya pilihan filter sendiri).
            'platform' => array_values(array_unique(array_merge([], ...array_map(
                fn (string $p) => \App\Enums\Platform::kelompok($p === 'facebook_group' ? 'facebook' : $p),
                \App\Support\Pilihan::daftar($request->query('platform'), array_column(\App\Enums\Platform::cases(), 'value')))))) ?: null,
            'polda' => $polda !== null && ctype_digit($polda) && (int) $polda > 0 ? (int) $polda : null,
            'wilayah' => $wilayah !== null && ctype_digit($wilayah) && (int) $wilayah > 0 ? (int) $wilayah : null,
            'rentang' => ($kodeRentang = Rentang::kode($rentang)) !== Rentang::SEMUA ? $kodeRentang : null,
            // Jendela waktu sendiri (jam setempat pengguna); bila diisi, menggantikan pilihan rentang.
            'dari' => $waktu($request->query('dari')),
            'sampai' => $waktu($request->query('sampai')),
            'urut' => in_array($urut, ['level', 'ews', 'mention', 'terbaru'], true) ? $urut : 'level',
        ];
    }

    private function queryIsu(Request $request, array $filter): Builder
    {
        $query = $this->cakupan->isu($request->user());
        $filterSumber = function (Builder $s) use ($filter) {
            $s->when($filter['platform'] ?? null, fn (Builder $q, $v) => $q->whereIn('platform', $v))
                ->tap(fn ($q) => $this->saringWaktuIsu($q, $filter));
        };
        $wilayahFilter = app(\App\Services\Wilayah\FilterWilayah::class)->siapkan($request->user(), $filter['polda'] ?? null, $filter['wilayah'] ?? null);
        $query->when($filter['topik'] ?? null, fn (Builder $q, $v) => $q->whereHas('kataKunci', fn (Builder $k) => $k->where('topik', $v)))
            ->when($filter['kata'] ?? null, fn (Builder $q, $v) => $q->whereHas('kataKunci', fn (Builder $k) => $k->where('kata', $v)))
            // Level hanya untuk data negatif, sama dengan Data Sentimen dan Ringkasan.
            ->when($filter['level'] ?? null, fn (Builder $q, $v) => $q->negatif()->where('level', $v))
            ->when($wilayahFilter['idsFilter'] !== null, fn (Builder $q) => $q->whereIn('satuan_wilayah_id', $wilayahFilter['idsFilter']))
            ->when($filter['platform'] ?? null, fn (Builder $q) => $q->whereHas('sumber', $filterSumber))
            // Data masuk periode menurut waktu masuk sistemnya (isu.created_at), aturan yang sama dengan Data Sentimen dan Ringkasan.
            ->tap(fn ($q) => $this->saringWaktuIsu($q, $filter, 'isu.created_at'));

        if (($filter['platform'] ?? null) || ($filter['rentang'] ?? null) || ($filter['dari'] ?? null) || ($filter['sampai'] ?? null)) {
            $query->withCount(['mention as mention_count' => fn (Builder $mention) => $mention->whereHas('sumber', $filterSumber)]);
        } else {
            $query->withCount('mention as mention_count');
        }
        match ($filter['urut']) {
            'level' => $query->orderByRaw("CASE level WHEN 'kritis' THEN 3 WHEN 'tinggi' THEN 2 WHEN 'sedang' THEN 1 ELSE 0 END DESC")->orderByDesc('skor')->orderByDesc('mention_count'),
            'mention' => $query->orderByDesc('mention_count')->orderByDesc('skor'),
            'terbaru' => $query->orderByRaw('dihitung_pada IS NULL')->orderByDesc('dihitung_pada')->orderByDesc('skor'),
            default => $query->orderByDesc('skor')->orderByDesc('mention_count'),
        };

        return $query->orderByDesc('isu.id');
    }

    public function antreanOperator(Request $request)
    {
        abort_unless($request->user()->punyaHak(Hak::IsuVerifikasi), 403);

        // Antrean isu digabung ke Antrean alert: pekerjaan verifikasinya sama.
        return redirect('/alarm?verifikasi=menunggu');
    }

    public function earlyWarning(Request $request, int $id): RedirectResponse
    {
        $isu = $this->cakupan->isu($request->user())->whereKey($id)->firstOrFail();
        $this->isu->kirimEarlyWarning($isu, $request->user());

        // Pengirim yang juga boleh membuat tiket langsung dibawa ke formulir tiket alert ini.
        if ($request->user()->punyaHak(Hak::TiketBuat) && $request->user()->punyaHak(Hak::MenuAlarm)) {
            return redirect('/alarm?id='.$isu->id.'#ews-next-action')->with('status', 'Peringatan dini terkirim. Pilih satuan tujuan, lalu buat tiket.');
        }

        return $this->kembaliKeAntreanIsu($request)->with('status', 'Data dikirim sebagai peringatan dini.');
    }

    public function tidakRelevan(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:2000']]);

        $isu = $this->cakupan->isu($request->user())->whereKey($id)->firstOrFail();
        $this->isu->tandaiTidakRelevan($isu, $request->user(), $data['alasan']);

        return $this->kembaliKeAntreanIsu($request)->with('status', 'Data ditandai tidak relevan.');
    }

    public function koreksiNegatif(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:2000', 'regex:/\S/'], 'berat' => ['nullable', 'in:ringan,jelas,berat']]);

        $isu = $this->cakupan->isu($request->user())->whereKey($id)->firstOrFail();
        $this->isu->koreksiKeNegatif($isu, $request->user(), $data['alasan'], ['ringan' => 1, 'jelas' => 2, 'berat' => 3][$data['berat'] ?? 'jelas']);

        return redirect('/alarm?verifikasi=semua&id='.$isu->id)->with('status', 'Sentimen dikoreksi ke negatif. Level sudah dihitung dan tiket bisa dibuat.');
    }

    public function nilaiSekarang(Request $request, int $id): RedirectResponse
    {
        $isu = $this->cakupan->isu($request->user())->whereKey($id)->firstOrFail();
        $status = $this->isu->nilaiSekarang($isu, $request->user());

        return redirect('/alarm?verifikasi=semua&id='.$isu->id)->with('status', match ($status) {
            'negatif' => 'Autonomus menilai sentimen ini negatif. Level sudah dihitung dan tiket bisa dibuat.',
            'tidak_relevan' => 'Postingan ini berbahasa asing, jadi sentimen ditandai tidak relevan.',
            'belum_dinilai' => 'Satu postingan sudah dinilai, tetapi masih ada postingan lain yang belum dinilai. Bila jelas negatif, gunakan Koreksi ke negatif.',
            default => 'Autonomus menilai sentimen ini positif atau netral: cukup diketahui. Bila tidak sesuai, gunakan Koreksi ke negatif.',
        });
    }

    /**
     * Wilayah isu ditetapkan atau diubah manual bila penentuan otomatis gagal atau keliru. Hak sama dengan
     * verifikasi (middleware); isu harus dalam cakupan, dan satuan harus dalam cakupan satuan pengguna.
     */
    public function tetapkanWilayah(Request $request, int $id): RedirectResponse
    {
        $isu = $this->cakupan->isu($request->user())->whereKey($id)->first();
        abort_if($isu === null, 403, 'Sentimen ini di luar wilayah Anda.');

        $data = $request->validate(['satuan_id' => ['required', 'integer']], [
            'satuan_id.required' => 'Pilih satuan wilayah.',
        ]);
        $satuan = $this->cakupan->satuan($request->user())->whereKey($data['satuan_id'])
            ->where('aktif', true)->whereIn('jenis', ['polda', 'polres', 'polresta', 'polrestabes', 'polsek'])->first();
        if ($satuan === null) {
            throw ValidationException::withMessages(['satuan_id' => 'Satuan tidak ada dalam wilayah Anda atau bukan Polda, Polres, atau Polsek.']);
        }

        $this->isu->tetapkanWilayah($isu, $satuan, $request->user());

        return redirect('/alarm?id='.$isu->id)->with('status', 'Wilayah sentimen ditetapkan ke '.$satuan->nama.'.');
    }

    /**
     * Operator yang memverifikasi kembali ke Antrean alert (tersisa yang menunggu).
     */
    private function kembaliKeAntreanIsu(Request $request): RedirectResponse
    {
        $referer = (string) $request->headers->get('referer');
        if (in_array(parse_url($referer, PHP_URL_PATH), ['/topik', '/dasbor'], true)) {
            return redirect($referer);
        }
        // Tanpa menu Antrean masuk, /alarm berakhir 403: kembali ke Topik (antrean verifikasinya ada di sana).
        if (! $request->user()->punyaHak(Hak::MenuAlarm)) {
            return redirect('/ringkasan');
        }
        if (parse_url($referer, PHP_URL_PATH) !== '/alarm') {
            return redirect('/alarm?verifikasi=menunggu');
        }

        // Pertahankan filter operator; id (alert yang sudah selesai) dan batas tidak ikut.
        parse_str((string) parse_url($referer, PHP_URL_QUERY), $query);
        $filter = array_filter(\Illuminate\Support\Arr::only($query, ['level', 'polda', 'wilayah', 'platform', 'rentang', 'tanpa_wilayah', 'urut']), 'is_string');

        return redirect('/alarm?'.http_build_query($filter + ['verifikasi' => 'menunggu']));
    }

    /**
     * Command Center membuat tiket dari isu yang sudah dikirim (PRD bagian 6, R3). Aturan peran dan
     * status ada di TiketService::buat(); di sini hanya validasi masukan dan penerjemahan galat.
     */
    public function buatTiketDariIsu(Request $request, int $id): RedirectResponse
    {
        $isu = $this->cakupan->isu($request->user())->whereKey($id)->firstOrFail();
        $data = $request->validate([
            'satuan_tujuan_id' => ['required', 'integer', 'exists:satuan,id'],
            'tingkat_urgensi' => ['required', Rule::in(['rendah', 'sedang', 'tinggi', 'kritis'])],
            'ringkasan' => ['required', 'string', 'max:255'],
            'capture' => ['nullable', 'file', 'max:10240', 'mimetypes:image/jpeg,image/png'],
        ]);
        unset($data['capture']);
        $kirim = $request->boolean('kirim');

        try {
            $tiket = $kirim
                ? $this->tiket->buatDanKirim($request->user(), $data + ['isu_id' => $isu->id])
                : $this->tiket->buat($request->user(), $data + ['isu_id' => $isu->id]);
        } catch (AuthorizationException|DomainException $e) {
            return back()->with('galat', $e->getMessage());
        }

        if ($capture = $request->file('capture')) {
            $path = $capture->storeAs('capture/'.$tiket->id, \Illuminate\Support\Str::random(40).'.'.$capture->extension(), config('filesystems.default'));
            if (is_string($path) && $path !== '') {
                $tiket->update(['capture_path' => $path]);
            }
        }

        return redirect('/tiket/'.$tiket->id)->with('status', $kirim
            ? 'Tiket '.$tiket->nomor.' dikirim ke '.$tiket->satuanTujuan->nama.'. Waktu respons mulai berjalan.'
            : 'Tiket '.$tiket->nomor.' dibuat. Pilih Kirim tiket ke satuan untuk meneruskannya.');
    }

    private const SINONIM_TOPIK = [
        'huru-hara' => 'kerusuhan', 'huruhara' => 'kerusuhan', 'rusuh' => 'kerusuhan',
        'ricuh' => 'kerusuhan', 'kericuhan' => 'kerusuhan',
    ];

    /** Himpunan kata label topik: huruf kecil, tanpa tanda baca selain tanda hubung, sinonim disatukan. */
    private function kataTopik(string $label): array
    {
        $kata = preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{N}\s-]/u', ' ', mb_strtolower($label))), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_map(fn ($k) => self::SINONIM_TOPIK[$k] ?? $k, $kata)));
    }
}
