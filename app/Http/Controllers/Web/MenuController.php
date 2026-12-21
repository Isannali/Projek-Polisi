<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Enums\Platform;
use App\Console\Commands\IngestKontenCommand;
use App\Enums\PeranKode;
use App\Enums\StatusTiket;
use App\Enums\StatusVerifikasi;
use App\Http\Controllers\Controller;
use App\Models\Isu;
use App\Models\KataKunci;
use App\Models\Mention;
use App\Models\PengambilanLog;
use App\Models\Pengguna;
use App\Models\RekapBulanan;
use App\Models\Satuan;
use App\Models\SumberKonten;
use App\Models\Tiket;
use App\Models\TiketEskalasi;
use App\Services\Dashboard\DashboardService;
use App\Services\Konfigurasi\ParameterService;
use App\Services\Tiket\PoinRespons;
use App\Services\Ingesti\JadwalApify;
use App\Services\Ingesti\ApifySumberKonten;
use App\Services\Ingesti\KendaliPengambilan;
use App\Services\Ingesti\PemicuWorkflow;
use App\Services\Tiket\TiketService;
use App\Services\Wilayah\CakupanTiket;
use App\Support\Rentang;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Menu web tambahan: Alarm, KPI, SPKT, Laporan, Pengaturan, Peta. */
class MenuController extends Controller
{
    public function __construct(
        private readonly CakupanTiket $cakupan,
        private readonly DashboardService $dashboard,
        private readonly TiketService $tiket,
    ) {}

    /** Jumlah alert per halaman di Antrean masuk. */
    private const ALERT_PER_HALAMAN = 10;

    public function alarm(Request $request)
    {
        $pengguna = $request->user();

        // Level boleh lebih dari satu, dipisah koma (mis. kritis,tinggi dari Ringkasan nasional).
        $levelDipilih = array_values(array_intersect(['kritis', 'tinggi', 'sedang', 'rendah'], explode(',', is_string($request->query('level')) ? $request->query('level') : '')));
        $level = $levelDipilih ? implode(',', $levelDipilih) : null;
        $wilayahFilter = app(\App\Services\Wilayah\FilterWilayah::class)->siapkan(
            $pengguna,
            $request->integer('polda') ?: null,
            $request->integer('wilayah') ?: null,
        );
        $wilayah = $wilayahFilter['wilayah'];
        // 'medsos' dan 'lain' = kelompok besar seperti di Topik; daftar berkoma dari tautan lama tetap dibaca.
        $platform = \App\Support\Pilihan::daftar($request->query('platform'), [...array_column(\App\Enums\Platform::cases(), 'value'), 'medsos', 'lain']);
        // Grup Facebook tidak punya pil sendiri: ikut Facebook, termasuk tautan lama platform=facebook_group.
        $platform = array_values(array_unique(str_replace('facebook_group', 'facebook', $platform)));
        $platformKueri = array_merge([], ...array_map(\App\Enums\Platform::kelompok(...), $platform));
        // Bawaan semua waktu (tanpa nilai); kode lama (24h, 7d, ...) tetap diterima.
        $rentang = Rentang::kode($request->query('rentang'));
        $rentang = $rentang === Rentang::SEMUA ? null : $rentang;
        $batas = Rentang::mulai($rentang);
        $tanpaWilayah = $request->boolean('tanpa_wilayah');
        // Hanya alert yang postingannya men-tag akun resmi Polda/Polres terdaftar (jenis mention 'tag').
        $mention = $request->boolean('mention');
        // Sudah viral: ada postingan dengan interaksi mencapai ambang Tinggi atau tayangan di atas batas Kritis, sama dengan Laporan pagi.
        $viral = $request->boolean('viral');
        // viral=potensi (tautan dialog Data Potensi Viral di Ringkasan): data yang sama dengan kartu itu.
        $potensi = $request->query('viral') === 'potensi';
        // Satu tanggal WIB (dari batang "Alert baru 7 hari" di Prioritas pimpinan); menggantikan rentang.
        $tanggal = $this->tanggalKpi($request->query('tanggal'));
        // Rentang tanggal WIB (dari Ringkasan); rentang eksplisit dan tanggal tunggal lebih diutamakan.
        $dari = $this->tanggalKpi($request->query('dari'));
        $sampai = $this->tanggalKpi($request->query('sampai'));
        if (! $dari || ! $sampai || $rentang || $tanggal) {
            $dari = $sampai = null;
        } elseif ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        // Potensi viral dipilih menurut waktu postingan dalam periode (tanggal, rentang, atau semua waktu), bukan waktu alert dibuat,
        // jadi periodenya tidak lagi menyaring created_at. Tautan Ringkasan selalu membawa dari/sampai.
        $idPotensi = $potensi ? array_map(fn (array $d) => (int) substr($d['kode'], 1), $this->dashboard->topikPotensiViral($pengguna,
            ($dari ?? $tanggal)?->copy()->startOfDay() ?? $batas ?? \Illuminate\Support\Carbon::createFromTimestamp(0),
            ($sampai ?? $tanggal ?? Rentang::akhir($rentang)?->timezone('Asia/Jakarta')->subSecond() ?? now('Asia/Jakarta'))->copy()->endOfDay(), PHP_INT_MAX)['daftar']) : null;
        // Kode topik kata kunci (dari kartu Topik di Prioritas pimpinan).
        $topik = is_string($request->query('topik')) && preg_match('/^[a-z0-9_]{1,60}$/', $request->query('topik')) ? $request->query('topik') : null;
        $cari = mb_substr(trim($request->teks('q')), 0, 120);
        // Bawaan level tertinggi dulu: yang Kritis tidak boleh tertutup alert Rendah yang lebih baru.
        $urut = in_array($request->query('urut'), ['terbaru', 'skor', 'terlama', 'interaksi', 'tayangan'], true) ? $request->query('urut') : 'level';
        // Antrean ini untuk diverifikasi: tanpa pilihan status, yang tampil hanya yang menunggu. Membuka satu alert
        // lewat id tetap menampilkannya apa pun statusnya; "semua" atau pilihan kosong menampilkan semua status.
        // Mencari juga menampilkan semua status: berita yang dicari bisa saja sudah diverifikasi.
        // "bawaan" dari panel filter berarti tanpa pilihan: dengan kata cari, semua status; tanpa itu, yang menunggu.
        $eksplisit = $request->has('verifikasi') && $request->query('verifikasi') !== 'bawaan';
        $statusPilihan = $eksplisit ? $request->query('verifikasi') : ($request->has('id') || $cari !== '' ? 'semua' : 'menunggu');
        $commandCenter = $pengguna->punyaHak(Hak::TiketBuat);
        $operator = $pengguna->punyaHak(Hak::IsuVerifikasi);
        $siapTiket = $commandCenter && ($request->boolean('siap_tiket') || $statusPilihan === 'siap_tiket');
        $verifikasi = ! $siapTiket && is_string($statusPilihan) ? StatusVerifikasi::tryFrom($statusPilihan) : null;

        // Cari: nomor alert (AL-000123), ringkasan, isi atau akun postingan, dan nama wilayah.
        // Tiap kata dicari sendiri dengan urutan bebas; satu kata boleh cocok di kolom mana pun.
        // Pencocokan teks itu berat, jadi dijalankan sekali; id hasilnya dipakai semua hitungan dan daftar di halaman ini.
        // shortcut: daftar id ditulis langsung ke tiap kueri, tinjau lagi bila satu pencarian bisa cocok dengan puluhan ribu data.
        $idCari = $cari === '' ? null : $this->cakupan->isu($pengguna)->where(fn ($w) => $w->where(function ($semua) use ($cari) {
            foreach (preg_split('/\s+/u', $cari, -1, PREG_SPLIT_NO_EMPTY) as $kata) {
                $semua->where(fn ($x) => $x->whereMirip('ringkasan', $kata)
                    ->orWhereHas('mention.sumber', fn ($s) => $s->whereMirip('teks', $kata)->orWhereMirip('akun', $kata))
                    ->orWhereIn('satuan_wilayah_id', Satuan::query()->whereMengandung('nama', $kata)->select('id')));
            }
        })
            ->when(preg_match('/^(?:AL-?)?0*(\d+)$/i', $cari, $nomor), fn ($w) => $w->orWhere('isu.id', (int) $nomor[1])))
            ->pluck('isu.id')->all();

        $tanpaStatus = $this->cakupan->isu($pengguna)
            ->when($wilayahFilter['idsFilter'] !== null, fn ($q) => $q->whereIn('satuan_wilayah_id', $wilayahFilter['idsFilter']))
            ->when($tanpaWilayah, fn ($q) => $q->whereNull('satuan_wilayah_id'))
            ->when($mention, fn ($q) => $q->whereHas('mention', fn ($m) => $m->where('jenis', 'tag')->whereNotNull('akun_resmi_satuan_id')))
            ->when($viral, fn ($q) => $q->whereHas('mention.sumber', fn ($s) => $s->where(fn ($v) => $v
                ->where('engagement', '>=', (int) app(\App\Services\Ews\SkorEws::class)->ambangAktif()['tinggi'])
                ->orWhere(fn ($t) => $t->where('impresi_tersedia', true)->where('impresi', '>', (int) app(ParameterService::class)->nilai('kritis_tayangan'))))))
            ->when($idCari !== null, fn ($q) => $q->whereIntegerInRaw('isu.id', $idCari))
            // Rentang memakai created_at agar sejalan dengan urutan "Terbaru" di bawah.
            ->when($potensi, fn ($q) => $q->whereKey($idPotensi))
            ->when($batas && ! $tanggal && ! $dari && ! $potensi, fn ($q) => Rentang::saring($q, 'created_at', $rentang))
            ->when($tanggal && ! $potensi, fn ($q) => $q->whereBetween('created_at', [$tanggal->copy()->startOfDay()->utc(), $tanggal->copy()->endOfDay()->utc()]))
            ->when($dari && ! $potensi, fn ($q) => $q->whereBetween('created_at', [$dari->copy()->startOfDay()->utc(), $sampai->copy()->endOfDay()->utc()]))
            ->when($topik, fn ($q) => $q->whereIn('kata_kunci_id', \App\Models\KataKunci::query()->where('topik', $topik)->select('id')));
        $belumBertiket = fn ($q) => $q->negatif()->whereDoesntHave('tiket')->where('status_verifikasi', '!=', StatusVerifikasi::TidakRelevan->value);
        // Angka tab status: filter lain (cari, wilayah, rentang, platform, level) tetap berlaku, hanya statusnya yang dilepas.
        $dasarStatus = (clone $tanpaStatus)
            ->when($platform, fn ($q) => $q->whereHas('mention.sumber', fn ($s) => $s->whereIn('platform', $platformKueri)))
            ->when($levelDipilih, fn ($q) => $q->negatif()->whereIn('level', $levelDipilih));
        $jumlahStatus = (clone $dasarStatus)->selectRaw('status_verifikasi, count(*) as jumlah')->groupBy('status_verifikasi')->pluck('jumlah', 'status_verifikasi');
        $jumlahStatus = $jumlahStatus->all() + ['semua' => (int) $jumlahStatus->sum()];
        $dasarSemuaPlatform = (clone $tanpaStatus)
            ->when($verifikasi, fn ($q) => $q->where('status_verifikasi', $verifikasi->value))
            ->when($siapTiket, $belumBertiket);
        $dasar = (clone $dasarSemuaPlatform)->when($platform, fn ($q) => $q->whereHas('mention.sumber', fn ($s) => $s->whereIn('platform', $platformKueri)));

        // Angka pil platform: alert per platform pada level yang sedang dipilih. Satu alert bisa terhitung di beberapa platform.
        $dasarLevel = (clone $dasarSemuaPlatform)->when($levelDipilih, fn ($q) => $q->negatif()->whereIn('level', $levelDipilih));
        $jumlahPlatform = \App\Models\Mention::query()
            ->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
            ->whereIn('mention.isu_id', (clone $dasarLevel)->select('isu.id'))
            ->selectRaw("case when sumber_konten.platform = 'facebook_group' then 'facebook' else sumber_konten.platform end as kode, count(distinct mention.isu_id) as jumlah")->groupBy('kode')->pluck('jumlah', 'kode');

        // Kelompok dihitung sendiri (alert berbeda): satu alert dengan postingan di dua platform tidak boleh terhitung dua kali.
        $jumlahKelompok = collect(['medsos', 'lain'])->mapWithKeys(fn ($k) => [$k => (clone $dasarLevel)
            ->whereHas('mention.sumber', fn ($s) => $s->whereIn('platform', \App\Enums\Platform::kelompok($k)))->count()])->all();

        $jumlahLevel = (clone $dasar)->negatif()->selectRaw('level, count(*) as jumlah')->groupBy('level')->pluck('jumlah', 'level');

        // Gulir tanpa batas seperti Topik: ?halaman=N menampilkan N×10 alert pertama (8 Desember 2026).
        $halaman = max(1, $request->integer('halaman', 1));
        $halamanDaftar = (clone $dasar)
            ->when($levelDipilih, fn ($q) => $q->negatif()->whereIn('level', $levelDipilih))
            ->with(['kataKunci:id,topik', 'kejadian', 'riwayatLevel', 'riwayatStatus.oleh:id,nama', 'tiket:id,isu_id', 'sumberLevel' => fn ($s) => $s->select('sumber_konten.*')])
            ->withCount('mention')
            // Di tab Siap dibuatkan tiket, peringatan dini yang sudah lewat batas waktu tiket selalu paling atas.
            ->when($siapTiket, fn ($q) => $q->orderByRaw('case when status_verifikasi = ? and diverifikasi_pada <= ? then 0 else 1 end', [
                StatusVerifikasi::Dikirim->value,
                now()->subMinutes((int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('tiket_batas_menit')),
            ]))
            ->when($urut === 'level', fn ($q) => $q->orderByRaw("case level when 'kritis' then 4 when 'tinggi' then 3 when 'sedang' then 2 else 1 end desc")->orderByDesc('created_at'))
            ->when($urut === 'skor', fn ($q) => $q->orderByDesc('skor')->orderByDesc('dihitung_pada'))
            // Urutan waktu memakai saat alert pertama terdeteksi (created_at), bukan dihitung_pada yang ikut berubah
            // setiap kali isu dihitung ulang; alert lama yang baru bertambah postingan tidak naik ke atas.
            ->when($urut === 'terlama', fn ($q) => $q->orderBy('created_at'))
            ->when($urut === 'terbaru', fn ($q) => $q->orderByDesc('created_at'))
            // Interaksi/tayangan tertinggi = angka postingan terbesar di alert itu; tayangan hanya dari platform yang menyediakannya.
            ->when(in_array($urut, ['interaksi', 'tayangan'], true), fn ($q) => $q->orderByDesc(\App\Models\SumberKonten::query()
                ->join('mention', 'mention.sumber_konten_id', '=', 'sumber_konten.id')->whereColumn('mention.isu_id', 'isu.id')
                ->when($urut === 'tayangan', fn ($s) => $s->where('impresi_tersedia', true))
                ->selectRaw($urut === 'interaksi' ? 'coalesce(max(engagement), 0)' : 'coalesce(max(impresi), 0)'))->orderByDesc('created_at'))
            ->orderByDesc('id')
            ->paginate(self::ALERT_PER_HALAMAN * $halaman, ['*'], 'halaman', 1);
        // Halaman di luar jangkauan (mis. alert terakhir di halaman itu baru saja diverifikasi): pindah ke halaman terakhir, bukan daftar kosong.
        $akhir = max(1, (int) ceil($halamanDaftar->total() / self::ALERT_PER_HALAMAN));
        if ($halaman > 1 && $halaman > $akhir) {
            return redirect($request->fullUrlWithQuery(['halaman' => $akhir > 1 ? $akhir : null]));
        }
        $daftar = $halamanDaftar->getCollection();

        $terpilih = $daftar->firstWhere('id', $request->integer('id'));
        if (! $terpilih && $request->integer('id')) {
            $terpilih = (clone $dasar)
                ->when($levelDipilih, fn ($q) => $q->negatif()->whereIn('level', $levelDipilih))
                ->with(['kataKunci:id,topik', 'riwayatLevel', 'riwayatStatus.oleh:id,nama', 'tiket:id,isu_id', 'sumberLevel' => fn ($s) => $s->select('sumber_konten.*')])
                ->withCount('mention')
                ->whereKey($request->integer('id'))
                ->first();

            if ($terpilih) {
                $daftar->prepend($terpilih);
            }
        }
        // Alert yang diminta tetapi tidak ada atau di luar cakupan tidak boleh diganti diam-diam dengan alert lain.
        abort_if($request->integer('id') && ! $terpilih, 404, 'Sentimen tidak ditemukan atau di luar wilayah Anda.');
        $terpilih ??= $daftar->first();
        // Nama satuan yang di-tag per alert, untuk label "Men-tag ..." di daftar dan rincian.
        $tagSatuan = \App\Models\Mention::query()->join('satuan', 'satuan.id', '=', 'mention.akun_resmi_satuan_id')
            ->whereIn('mention.isu_id', $daftar->pluck('id'))->where('mention.jenis', 'tag')
            ->orderBy('satuan.nama')->get(['mention.isu_id', 'satuan.nama'])->groupBy('isu_id')->map(fn ($g) => $g->pluck('nama')->unique()->values()->all());
        if ($request->query('id') && $terpilih) {
            $pengguna->unreadNotifications()->get()->where('data.isu_id', $terpilih->id)->each->markAsRead();
        }

        $konten = $terpilih ? $terpilih->sumber()->orderByDesc('diambil_pada')->orderByDesc('sumber_konten.id')->get(['sumber_konten.*']) : collect();

        $entitas = [];
        foreach ($konten as $item) {
            foreach (array_merge(($item->entitas ?? [])['organisasi'] ?? [], ($item->entitas ?? [])['lokasi'] ?? []) as $nama) {
                $entitas[$nama] = ($entitas[$nama] ?? 0) + 1;
            }
        }
        arsort($entitas);

        $mentionResmi = $terpilih
            ? $terpilih->mention()->whereNotNull('akun_resmi_satuan_id')->with('sumber:id,platform,akun,teks,tautan,diambil_pada')->get()
            : collect();

        // Form tiket hanya untuk pemegang hak buat tiket, pada alert tanpa tiket. Alert yang masih menunggu
        // hanya boleh langsung dikirim; yang sudah menjadi peringatan dini juga boleh disimpan sebagai draf.
        $belumBertiket = $commandCenter && $terpilih && $terpilih->negatif() && ! $terpilih->tiket()->exists();
        $bisaBuatTiket = $belumBertiket && $terpilih->status_verifikasi === StatusVerifikasi::Dikirim;
        $bisaKirimLangsung = $belumBertiket && $terpilih->status_verifikasi === StatusVerifikasi::Menunggu;
        // Polda memilih dirinya sendiri atau Polres di bawahnya; Mabes hanya memilih Polda.
        $poldaSendiri = $pengguna->perananAktif()->contains(fn ($item) => $item->peran === PeranKode::Supervisor && $item->cakupan->jenis === 'polda')
            && ! $pengguna->perananAktif()->contains(fn ($item) => $item->cakupan->jenis === 'mabes');

        // Rekomendasi tujuan: Polda yang membawahi wilayah yang terdeteksi pada postingan.
        $wilayahIsu = $terpilih?->satuan_wilayah_id ? Satuan::find($terpilih->satuan_wilayah_id) : null;
        $poldaRekomendasi = $wilayahIsu
            ? Satuan::where('aktif', true)->where('jenis', 'polda')->whereIn('id', array_filter(explode('/', (string) $wilayahIsu->path)))->first()
            : null;

        $wilayahPilihan = Satuan::whereIn('id', $this->cakupan->isu($pengguna)->whereNotNull('satuan_wilayah_id')->select('satuan_wilayah_id'))
            ->orderBy('nama')
            ->get(['id', 'nama']);

        // Pil topik di kartu (QC 15 Des): jumlah postingan berbeda per topik dalam cakupan pengguna, untuk topik yang tampil saja.
        $jumlahTopik = $this->cakupan->isu($pengguna)->whereIn('isu.kejadian_id', $daftar->pluck('kejadian_id')->filter()->unique())
            ->join('mention', 'mention.isu_id', '=', 'isu.id')->groupBy('isu.kejadian_id')
            ->selectRaw('isu.kejadian_id as k, count(distinct mention.sumber_konten_id) as n')->pluck('n', 'k');

        return view('alarm.index', [
            'daftar' => $daftar,
            'jumlahTopik' => $jumlahTopik,
            'halamanDaftar' => $halamanDaftar,
            'halaman' => $halaman,
            'terpilih' => $terpilih,
            'trenIsu' => $terpilih ? $this->dashboard->trenIsu($terpilih) : [],
            'trenIsuJam' => $terpilih ? $this->dashboard->trenIsu($terpilih, 'jam') : [],
            'trenKasus' => $terpilih?->kejadian_id ? $this->dashboard->trenKasus($pengguna, $terpilih->kejadian_id) : [],
            'mention' => $terpilih?->mention_count ?? 0,
            'tiketTerkait' => $terpilih ? $this->cakupan->tiket($pengguna)->where('isu_id', $terpilih->id)->with('satuanTujuan:id,nama')->latest('id')->limit(5)->get() : collect(),
            'jumlahLevel' => $jumlahLevel,
            'jumlahPlatform' => $jumlahPlatform,
            'jumlahSemuaPlatform' => $dasarLevel->count(),
            'jumlahStatus' => $jumlahStatus,
            'verifikasiBawaan' => ! $eksplisit && ! $request->has('id') && $cari === '',
            // Badge Antrean masuk juga menghitung ini (Menu::jumlah); tampilan bawaan hanya yang menunggu, jadi disebut terpisah.
            // Ikut filter aktif seperti catatan terlambat; tidak disebut di tab Siap dibuatkan tiket itu sendiri.
            'siapTiketJumlah' => $commandCenter && ! $siapTiket && ! $eksplisit && ! $request->has('id') && $cari === ''
                ? (clone $dasarStatus)->negatif()->where('status_verifikasi', StatusVerifikasi::Dikirim->value)->whereDoesntHave('tiket')->count() : 0,
            // Ikut filter yang sedang aktif (kecuali status), supaya angkanya sama dengan alert bertanda "Lewat batas tiket" di daftar.
            'terlambatTiketJumlah' => $commandCenter ? (clone $dasarStatus)->terlambatTiket()->count() : 0,
            'terlambatTiketId' => $commandCenter ? $this->cakupan->isu($pengguna)->terlambatTiket()->whereKey($daftar->pluck('id'))->pluck('id')->all() : [],
            'filter' => ['q' =>$cari !== '' ? $cari : null, 'level' => $level, 'polda' => $wilayahFilter['polda'], 'wilayah' => $wilayah, 'platform' => \App\Support\Pilihan::teks($platform), 'rentang' => $rentang, 'tanpa_wilayah' => $tanpaWilayah ? 1 : null, 'mention' => $mention ? 1 : null, 'viral' => $potensi ? 'potensi' : ($viral ? 1 : null), 'tanggal' => $tanggal?->toDateString(), 'dari' => $dari?->toDateString(), 'sampai' => $sampai?->toDateString(), 'topik' => $topik, 'verifikasi' => $siapTiket ? null : ($verifikasi?->value ?? 'semua'), 'siap_tiket' => $siapTiket ? 1 : null, 'urut' => $urut === 'level' ? null : $urut],
            'wilayahFilter' => $wilayahFilter,
            'wilayahPilihan' => $wilayahPilihan,
            'jumlahKelompok' => $jumlahKelompok,
            'platformPilihan' => array_filter(\App\Enums\Platform::urutan(), fn ($p) => $p !== \App\Enums\Platform::FacebookGroup),
            'satuanWilayahBaru' => $operator && $terpilih
                ? $this->cakupan->satuan($pengguna)->where('aktif', true)->whereIn('jenis', ['polda', 'polres', 'polresta', 'polrestabes', 'polsek'])->orderBy('nama')->get(['id', 'nama', 'jenis'])
                : collect(),
            'namaWilayah' => $terpilih?->satuan_wilayah_id ? Satuan::whereKey($terpilih->satuan_wilayah_id)->value('nama') : null,
            'konten' => $konten,
            'topik' => $terpilih ? $this->topikAlert($pengguna, $terpilih) : null,
            'platformKonten' => collect(\App\Enums\Platform::urutkan($konten->countBy('platform'))),
            // Belum ada postingan yang dinilai sentimennya: skor dan persen negatif ditulis "Belum dinilai", bukan 0% yang terbaca aman (9 Des 2026).
            'belumDinilai' => $belumDinilai = $konten->isNotEmpty() && $konten->whereNotNull('sentimen')->isEmpty(),
            'persenNegatif' => $konten->isNotEmpty() && ! $belumDinilai ? (int) round($konten->where('sentimen', 'negatif')->count() / $konten->count() * 100) : null,
            'engagement' => (int) $konten->sum('engagement'),
            'entitas' => array_slice($entitas, 0, 6, true),
            'mentionResmi' => $mentionResmi,
            'tagSatuan' => $tagSatuan,
            'serupa' => $terpilih ? $this->isuSerupa($pengguna, $terpilih) : collect(),
            'komentarPanel' => $terpilih ? $this->panelKomentar($konten) : null,
            'bisaBuatTiket' => $bisaBuatTiket,
            'bisaKirimLangsung' => $bisaKirimLangsung,
            'commandCenter' => $commandCenter,
            'poldaPilihan' => $bisaBuatTiket || $bisaKirimLangsung
                ? $this->cakupan->satuan($pengguna)->where('aktif', true)->whereIn('jenis', $poldaSendiri ? ['polda', ...TiketService::JENIS_POLRES] : ['mabes', 'polda'])->orderBy('nama')->get(['id', 'nama', 'jenis'])
                : collect(),
            'poldaRekomendasi' => $poldaRekomendasi,
            'poldaSendiri' => $poldaSendiri,
            'operator' => $operator,
            'ambangEws' => app(\App\Services\Ews\SkorEws::class)->ambangAktif(),
            'kritisViews' => ['di_atas' => app(ParameterService::class)->nilai('kritis_tayangan'), 'negatif' => app(ParameterService::class)->nilai('kritis_negatif_persen')],
        ]);
    }

    /**
     * Panel "Komentar warga": hanya saat sakelar komentar menyala (sebelum migrasi tabel komentar belum ada).
     * Postingan utamanya sama dengan yang dipakai level: yang paling banyak komentar bersentimen.
     */
    private function panelKomentar($konten): ?array
    {
        $parameter = app(\App\Services\Konfigurasi\ParameterService::class);
        if (! $parameter->nilai('komentar_aktif')) {
            return null;
        }
        $utama = $konten->whereNotNull('komentar_dicek')
            ->sortByDesc(fn ($s) => (int) $s->komentar_negatif + (int) $s->komentar_positif)->first();
        if ($utama === null) {
            return null;
        }

        $hitung = app(\App\Services\Ingesti\KomentarNegatif::class)->hitung($utama->id);
        $baris = fn () => \Illuminate\Support\Facades\DB::table('komentar_postingan')->where('sumber_konten_id', $utama->id);
        $bersentimen = $hitung['negatif'] + $hitung['positif'];
        $minimal = (int) $parameter->nilai('komentar_minimal');

        return $hitung + [
            'netral' => $baris()->where('sentimen', 'netral')->whereNull('akun_resmi_satuan_id')->count(),
            'persen' => $bersentimen >= $minimal && $bersentimen > 0 ? (int) round($hitung['negatif'] / $bersentimen * 100) : null,
            'minimal' => $minimal,
            // Komentar tidak menyimpan alamatnya sendiri; yang bisa dibuka untuk memeriksa adalah postingan asalnya.
            'tautan' => $utama->tautanPublik(),
            'resmi' => $baris()->join('satuan', 'satuan.id', '=', 'komentar_postingan.akun_resmi_satuan_id')
                ->whereNotNull('akun_resmi_satuan_id')->groupBy('komentar_postingan.akun', 'satuan.nama')
                ->selectRaw('komentar_postingan.akun as akun, satuan.nama as satuan, min(komentar_postingan.diambil_pada) as pada')
                ->orderBy('pada')->limit(5)->get()
                ->each(fn ($r) => $r->pada = \Illuminate\Support\Carbon::parse($r->pada)),
            'negatifTerbaru' => $baris()->where('sentimen', 'negatif')->whereNotNull('teks')->orderByDesc('id')->limit(20)
                ->get(['akun', 'teks', 'sentimen_oleh', 'tautan'])
                ->each(fn ($r) => $r->teks = \Illuminate\Support\Str::limit($r->teks, 280)),
        ];
    }

    /** Topik alert terpilih, hanya dari alert dalam cakupan pengguna. */
    private function topikAlert(Pengguna $pengguna, Isu $isu): ?array
    {
        if (! $isu->kejadian_id) {
            return null;
        }

        $alert = $this->cakupan->isu($pengguna)->where('kejadian_id', $isu->kejadian_id)->with('sumber')->get();

        return ['judul' => $isu->kejadian->judul] + app(\App\Services\Isu\KejadianService::class)->ringkasan($alert);
    }

    /**
     * Isu lain di satuan yang sama dalam 30 hari terakhir, untuk pembanding penanganan.
     */
    private function isuSerupa(Pengguna $pengguna, Isu $isu): \Illuminate\Support\Collection
    {
        return $this->cakupan->isu($pengguna)
            ->whereKeyNot($isu->id)
            ->when($isu->satuan_wilayah_id, fn ($q) => $q->where('satuan_wilayah_id', $isu->satuan_wilayah_id))
            ->where('dihitung_pada', '>=', now()->subDays(30))
            ->with('tiket:id,isu_id,nomor,status')
            ->orderByDesc('skor')
            ->limit(3)
            ->get();
    }

    public function kpi(Request $request)
    {
        $pengguna = $request->user();
        [$awalPeriode, $akhirPeriode, $periodeOtomatis] = $this->periodeKpi($request);
        // Periode lama dihitung dengan tabel poin yang berlaku pada akhir periode itu.
        app(\App\Services\Konfigurasi\ParameterService::class)->aturanPada($akhirPeriode);
        $sebulan = $awalPeriode->isSameDay($awalPeriode->copy()->startOfMonth())
            && $akhirPeriode->isSameDay($akhirPeriode->copy()->endOfMonth())
            && $awalPeriode->month === $akhirPeriode->month
            && $awalPeriode->year === $akhirPeriode->year;

        // Pembanding: bulan sebelumnya bila periode satu bulan penuh, selain itu periode sebelumnya dengan lama yang sama.
        if ($sebulan) {
            $awalLalu = $awalPeriode->copy()->subMonthNoOverflow()->startOfMonth();
            $akhirLalu = $awalLalu->copy()->endOfMonth();
        } else {
            $jumlahHari = (int) $awalPeriode->copy()->startOfDay()->diffInDays($akhirPeriode->copy()->startOfDay(), true) + 1;
            $awalLalu = $awalPeriode->copy()->subDays($jumlahHari)->startOfDay();
            $akhirLalu = $awalPeriode->copy()->subDay()->endOfDay();
        }

        // Semua angka periode memakai tiket yang ditutup dalam periode terpilih.
        $poinBulan = $this->cakupan->tiket($pengguna)
            ->whereNotNull('poin_respons')
            ->whereBetween('ditutup_pada', [$awalPeriode->copy()->utc(), $akhirPeriode->copy()->utc()]);

        [$level, $poldaId, $banyakPolda] = $this->levelKpi($request, $pengguna);
        // Poin tiket Polda yang dikerjakan lewat link ada pada penerima link, jadi dihitung di kedua tingkat.
        $penerima = app(\App\Services\Tiket\KinerjaPenerima::class)->hitung($this->cakupan->tiket($pengguna), $this->cakupan->satuan($pengguna), $awalPeriode, $akhirPeriode);
        // Halaman KPI hanya memakai jumlah tiket per status dan tren 7 hari dari ringkasan dasbor.
        $ringkas = ['tiket' => ['per_status' => $this->dashboard->perStatusTiket($pengguna)], 'analitik' => ['tren_7_hari' => $this->dashboard->tren7Hari($pengguna)]];

        // Durasi KPI: ditugaskan sampai ditutup, sama dengan dasar poin. Periode pembanding ikut diambil.
        $poin = app(PoinRespons::class);
        $ditutup = PoinRespons::denganLog(PoinRespons::denganPenugasan($this->cakupan->tiket($pengguna)))
            ->addSelect(DB::raw(PoinRespons::sqlDieksekusiLewatLink().' as lewat_link'))
            ->whereNotNull('ditutup_pada')
            ->whereBetween('ditutup_pada', [$awalLalu->copy()->utc(), $akhirPeriode->copy()->utc()])
            ->get()
            ->map(function (Tiket $tiket) use ($poin) {
                $detik = $poin->durasiDetik($tiket);

                return ['satuan' => $tiket->satuan_tujuan_id, 'lewat_link' => (bool) $tiket->lewat_link, 'waktu' => $tiket->ditutup_pada, 'detik' => $detik, 'menit' => intdiv($detik, 60)];
            });

        $bulanIni = $ditutup->filter(fn (array $t) => $t['waktu']->gte($awalPeriode) && $t['waktu']->lte($akhirPeriode));
        $bulanLalu = $ditutup->filter(fn (array $t) => $t['waktu']->gte($awalLalu) && $t['waktu']->lte($akhirLalu));
        $menit = $bulanIni->pluck('menit');
        $durasiPolres = $level === 'polres'
            ? $bulanIni->where('lewat_link', false)->groupBy('satuan')->map(fn ($tiket, $id) => (object) [
                'satuan_tujuan_id' => $id,
                'jumlah_durasi' => $tiket->count(),
                'total_detik' => $tiket->sum('detik'),
            ])->values()
            : collect();
        // Tiket yang dialihkan: penalti tanpa respons satuan lama tercatat di ledger saat dialihkan, tidak ikut pindah.
        $telatAlih = \App\Models\KpiLedger::query()->where('jenis', 'dialihkan')
            ->whereIn('satuan_id', $this->cakupan->satuan($pengguna)->select('satuan.id'))
            ->whereBetween('ditugaskan_pada', [$awalPeriode->copy()->utc(), $akhirPeriode->copy()->utc()])
            ->selectRaw('satuan_id as satuan_tujuan_id, 0 as tiket, 0 as respons, 0 as penyelesaian, count(*) as diam')
            ->groupBy('satuan_id')->get()->toBase();
        // Tingkat Polda: Polda fokus (Wilayah pengambilan data) dalam cakupan selalu tampil, walau belum punya tiket.
        $kodeFokus = app(ParameterService::class)->wilayahPengambilan();
        $poldaFokus = $level === 'polda'
            ? $this->cakupan->satuan($pengguna)->where('jenis', 'polda')->when($kodeFokus !== null, fn ($q) => $q->whereIn('kode', $kodeFokus))->get(['satuan.id', 'nama'])
            : collect();
        $papan = $this->papanKpi(clone $poinBulan, $this->tanpaRespons($pengguna, $awalPeriode, $akhirPeriode), $level, $penerima->merge($telatAlih), $durasiPolres, $poldaId, $poldaFokus);

        // Sebaran memakai batas yang sama persis dengan aturan poin.
        $sebaran = [];
        $batasBawah = 0;
        foreach (app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_respons') as $baris) {
            $sebaran[] = ['label' => $baris['label'], 'jumlah' => $bulanIni->whereBetween('detik', [$batasBawah, $baris['kurang_dari_detik'] - 1])->count()];
            $batasBawah = $baris['kurang_dari_detik'];
        }
        $sebaran[] = ['label' => 'Lebih dari '.intdiv($batasBawah, 60).' menit', 'jumlah' => $bulanIni->where('detik', '>=', $batasBawah)->count()];

        // Tiket yang sudah ditugaskan dan belum ditutup. Poinnya masih estimasi.
        $aktif = PoinRespons::denganLog(PoinRespons::denganPenugasan($this->cakupan->tiket($pengguna)))
            ->whereNotIn('status', [StatusTiket::Baru->value, ...StatusTiket::nilaiSelesai()])
            ->with('satuanTujuan:id,nama')
            ->withCount('bukti')
            ->orderBy('sla_batas_at')
            ->orderBy('id')
            ->paginate(10, pageName: 'aktif')
            ->withQueryString()
            ->through(fn (Tiket $tiket) => [
                'tiket' => $tiket,
                'ditugaskan' => $poin->ditugaskanPada($tiket),
                'menit' => intdiv($poin->durasiDetik($tiket), 60),
                'estimasi' => $poin->estimasi($tiket),
                'alasan' => $poin->alasanEstimasi($tiket),
            ]);

        $data = [
            'ringkas' => $ringkas,
            'papan' => $papan,
            'logoPolda' => $level === 'polda' ? Satuan::whereIn('id', $papan->pluck('id'))->pluck('kode', 'id')->map(fn ($kode) => Satuan::logoPolda($kode)) : collect(),
            'level' => $level,
            'poldaNama' => $poldaId ? Satuan::whereKey($poldaId)->value('nama') : null,
            'poldaId' => $poldaId,
            'banyakPolda' => $banyakPolda,
            'levelLabel' => $level === 'polda' ? 'Polda' : 'Polres',
            'bulanIni' => $this->labelPeriode($awalPeriode, $akhirPeriode, $sebulan),
            'periodeOtomatis' => $periodeOtomatis,
            'bulanParam' => $awalPeriode->format('Y-m'),
            'dariParam' => $awalPeriode->format('Y-m-d'),
            'sampaiParam' => $akhirPeriode->format('Y-m-d'),
            'bulanLalu' => $this->labelPeriode($awalLalu, $akhirLalu, $sebulan),
            'kpi' => [
                'ditutup' => $bulanIni->count(),
                'selesaiSatuJam' => $bulanIni->where('detik', '<=', 3600)->count(),
                'rataDurasi' => $bulanIni->isNotEmpty() ? (int) round($menit->avg()) : null,
                // Satu rumus dengan papan peringkat: respons + penyelesaian + penalti tiket tanpa respons,
                // dibagi jumlah tiket yang ikut dihitung (ditutup + tanpa respons).
                'diam' => $diam = $this->tanpaRespons($pengguna, $awalPeriode, $akhirPeriode)->count() + (int) $telatAlih->sum('diam'),
                'poinTotal' => $poinTotal = (int) (clone $poinBulan)->sum(DB::raw('poin_respons + coalesce(poin_penyelesaian, 0)')) + $diam * (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_di_atas_tiga_jam'),
                'poinRata' => ($dihitung = (clone $poinBulan)->count() + $diam) > 0 ? round($poinTotal / $dihitung, 2) : 0.0,
            ],
            'sebaran' => $sebaran,
            'aktif' => $aktif,
            'perbandingan' => [
                'tiket' => ['lalu' => $bulanLalu->count(), 'ini' => $bulanIni->count()],
                'durasi' => [
                    'lalu' => $bulanLalu->isNotEmpty() ? (int) round($bulanLalu->avg('menit')) : null,
                    'ini' => $bulanIni->isNotEmpty() ? (int) round($bulanIni->avg('menit')) : null,
                ],
            ],
            'aturanPoin' => app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_respons'),
            'poinDiAtasTigaJam' => (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_di_atas_tiga_jam'),
            'versiKebijakan' => app(\App\Services\Konfigurasi\ParameterService::class)->versiPoin(),
            'aturanSelesai' => app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian'),
            'poinSelesaiLewat' => (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian_lewat'),
        ];

        // Unduhan halaman ini memuat yang sedang dilihat (periode, tingkat, peringkat), bukan laporan bulanan nasional.
        if ($request->query('unduh') === 'pdf') {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('laporan.kinerja-pdf', $data)->setPaper([0, 0, 1440, 810])->setOption('isFontSubsettingEnabled', true)
                ->download('rekap-kinerja-'.$awalPeriode->format('Ymd').'-'.$akhirPeriode->format('Ymd').'.pdf')->header('Cache-Control', 'private, no-store');
        }

        return view('kpi', $data);
    }

    /**
     * Periode KPI: ?dari dan ?sampai (YYYY-MM-DD) lebih dulu. Bila tidak lengkap, ?bulan (YYYY-MM)
     * dipakai sebagai pintasan satu bulan penuh. Tanpa keduanya, bulan berjalan.
     * Batas hari mengikuti WIB; ubah ke UTC sebelum dipakai di query.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodeKpi(Request $request): array
    {
        $dari = $this->tanggalKpi($request->query('dari'));
        $sampai = $this->tanggalKpi($request->query('sampai'));

        if ($dari !== null && $sampai !== null) {
            [$dari, $sampai] = $sampai->lt($dari) ? [$sampai, $dari] : [$dari, $sampai];

            return [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay(), false];
        }

        $otomatis = false;
        $mentah = $request->query('bulan');
        if (is_string($mentah) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mentah) === 1) {
            $bulan = $this->bulanKpi($mentah);
        } else {
            [$bulan, $otomatis] = $this->bulanBawaan($this->cakupan->tiket($request->user()));
        }

        return [$bulan->copy()->startOfMonth(), $bulan->copy()->endOfMonth(), $otomatis];
    }

    /**
     * Bulan bawaan KPI dan Laporan: bulan berjalan, kecuali belum ada tiket ditutup di bulan ini
     * sedangkan bulan lalu sudah ada. Awal bulan jadi tidak kosong; halaman wajib menyebutnya.
     *
     * @return array{0: Carbon, 1: bool} bulan dan penanda "dialihkan otomatis ke bulan lalu"
     */
    private function bulanBawaan(Builder $tiket): array
    {
        $ini = now('Asia/Jakarta')->startOfMonth();
        $ada = fn (Carbon $bulan) => (clone $tiket)->whereBetween('ditutup_pada', [$bulan->copy()->startOfMonth()->utc(), $bulan->copy()->endOfMonth()->utc()])->exists();
        $lalu = $ini->copy()->subMonthNoOverflow();

        return ! $ada($ini) && $ada($lalu) ? [$lalu, true] : [$ini, false];
    }

    /**
     * Tanggal dari query (format YYYY-MM-DD). Tanggal yang tidak ada di kalender dianggap tidak valid.
     */
    private function tanggalKpi(mixed $mentah): ?Carbon
    {
        if (! is_string($mentah) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $mentah) !== 1) {
            return null;
        }

        $tanggal = Carbon::createFromFormat('!Y-m-d', $mentah, 'Asia/Jakarta');

        return $tanggal !== false && $tanggal->format('Y-m-d') === $mentah ? $tanggal : null;
    }

    /**
     * Bulan dari query `bulan` (format YYYY-MM). Nilai yang tidak valid memakai bulan berjalan.
     */
    private function bulanKpi(mixed $mentah): Carbon
    {
        if (is_string($mentah) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mentah) === 1) {
            return Carbon::createFromFormat('!Y-m', $mentah, 'Asia/Jakarta');
        }

        return now('Asia/Jakarta')->startOfMonth();
    }

    /**
     * Tingkat peringkat dan Polda yang dibuka: [level, id Polda atau null]. Tampilan awal adalah papan Polda;
     * pengguna yang hanya melihat satu Polda langsung masuk ke peringkat Polres-nya. `polda` hanya berlaku
     * bila Polda itu ada dalam cakupan pengguna.
     *
     * @return array{0: string, 1: ?int, 2: bool} level, id Polda, dan apakah cakupan memuat lebih dari satu Polda
     */
    private function levelKpi(Request $request, Pengguna $pengguna): array
    {
        $polda = $this->cakupan->satuan($pengguna)->where('jenis', 'polda')->pluck('id');
        $level = $request->query('level');
        $dipilih = filter_var($request->query('polda'), FILTER_VALIDATE_INT);

        if (! in_array($level, ['polda', 'polres'], true)) {
            $level = $polda->count() > 1 ? 'polda' : 'polres';
        }

        return [$level, $level === 'polres' ? ($polda->contains($dipilih) ? $dipilih : ($polda->count() === 1 ? $polda->first() : null)) : null, $polda->count() > 1];
    }

    /**
     * Tiket terkirim pada periode ini yang melewati batas poin terakhir tanpa satu bukti pun. Tanpa ini,
     * satuan yang diam tidak pernah minus sementara satuan yang terlambat minus.
     */
    private function tanpaRespons(Pengguna $pengguna, Carbon $awal, Carbon $akhir): Builder
    {
        $batas = now()->utc()->subSeconds(PoinRespons::batasPenaltiDetik());
        $ditugaskan = DB::raw("coalesce(tiket.dialihkan_pada, (select min(waktu) from tiket_status_log where tiket_id = tiket.id and ke = 'terkirim'), tiket.created_at)");

        return $this->cakupan->tiket($pengguna)
            ->whereNotIn('status', [StatusTiket::Baru->value, ...StatusTiket::nilaiSelesai()])
            ->whereDoesntHave('bukti')
            ->whereBetween($ditugaskan, [$awal->copy()->utc(), $akhir->copy()->utc()->min($batas)]);
    }

    /**
     * Peringkat per tingkat. Polda: satuan berjenis polda. Polres: polres, polresta, atau polrestabes.
     * Tiket ke satuan di bawah tingkat itu (mis. Polsek) masuk ke induknya. Satuan yang tidak punya
     * induk di tingkat itu tampil sendiri. Tiket Polda yang dikerjakan lewat link dihitung ke penerima linknya
     * (KPI mengikuti pelaksana); tiket yang dikerjakan Polda sendiri tampil sebagai baris "(dikerjakan sendiri)"
     * di peringkat Polres, sehingga jumlah baris sama dengan skor Polda. $poldaId membatasi peringkat Polres pada satu Polda.
     * Semua satuan ditampilkan, termasuk yang minus.
     *
     * @return \Illuminate\Support\Collection<int, array{nama: string, tiket: int, respons: int, penyelesaian: int, diam: int, poin: int, rata: float, jumlah_durasi: int, total_detik: int, rata_detik: ?float}>
     */
    private function papanKpi(Builder $poinBulan, Builder $tanpaRespons, string $level, \Illuminate\Support\Collection $penerima, \Illuminate\Support\Collection $durasiPolres, ?int $poldaId = null, \Illuminate\Support\Collection $poldaFokus = new \Illuminate\Support\Collection): \Illuminate\Support\Collection
    {
        $ditutup = $poinBulan
            ->whereRaw('not '.PoinRespons::sqlDieksekusiLewatLink())
            ->selectRaw('satuan_tujuan_id, count(*) as tiket, sum(poin_respons) as respons, sum(coalesce(poin_penyelesaian, 0)) as penyelesaian, 0 as diam')
            ->groupBy('satuan_tujuan_id')
            ->get();
        $diam = $tanpaRespons
            ->selectRaw('satuan_tujuan_id, 0 as tiket, 0 as respons, 0 as penyelesaian, count(*) as diam')
            ->groupBy('satuan_tujuan_id')
            ->get();
        // Tingkat Polres juga memuat kinerja penerima link penanganan.
        $perSatuan = $ditutup->toBase()->merge($diam)->merge($penerima)->merge($durasiPolres);
        $penalti = (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_di_atas_tiga_jam');

        $tujuan = Satuan::whereIn('id', $perSatuan->pluck('satuan_tujuan_id'))
            ->get(['id', 'nama', 'jenis', 'path'])
            ->keyBy('id');
        $idLeluhur = $tujuan->flatMap(fn (Satuan $s) => $this->idPath($s))->unique()->values();
        $semua = Satuan::whereIn('id', $idLeluhur)->get(['id', 'nama', 'jenis'])->keyBy('id');
        $jenisTingkat = $level === 'polda' ? ['polda'] : ['polres', 'polresta', 'polrestabes'];

        $kosong = ['tiket' => 0, 'respons' => 0, 'penyelesaian' => 0, 'diam' => 0, 'jumlah_durasi' => 0, 'total_detik' => 0];
        $kelompok = [];
        foreach ($poldaFokus as $polda) {
            $kelompok[$polda->id] = ['id' => $polda->id, 'nama' => $polda->nama, 'jenis' => $polda->jenis] + $kosong;
        }
        foreach ($perSatuan as $baris) {
            $satuan = $tujuan->get($baris->satuan_tujuan_id);
            if ($satuan === null) {
                continue;
            }

            if ($poldaId !== null && ! in_array($poldaId, $this->idPath($satuan), true)) {
                continue;
            }

            $kunci = $this->satuanTingkat($satuan, $jenisTingkat, $semua) ?? $satuan;
            $nama = $level === 'polres' && $kunci->jenis === 'polda' ? $kunci->nama.' (dikerjakan sendiri)' : $kunci->nama;
            $kelompok[$kunci->id] ??= ['id' => $kunci->id, 'nama' => $nama, 'jenis' => $kunci->jenis] + $kosong;
            foreach (['tiket', 'respons', 'penyelesaian', 'diam', 'jumlah_durasi', 'total_detik'] as $kolom) {
                $kelompok[$kunci->id][$kolom] += (int) ($baris->{$kolom} ?? 0);
            }
        }

        $papan = collect($kelompok)
            ->map(function (array $k) use ($penalti) {
                $poin = $k['respons'] + $k['penyelesaian'] + $k['diam'] * $penalti;

                return $k + [
                    'poin' => $poin,
                    'rata' => $poin / max(1, $k['tiket'] + $k['diam']),
                    'rata_detik' => $k['jumlah_durasi'] ? $k['total_detik'] / $k['jumlah_durasi'] : null,
                ];
            });

        return ($level === 'polda'
            // Polda yang punya tiket di atas, urut poin; Polda fokus tanpa tiket di bawah, urut nama.
            ? $papan->sortBy(fn (array $k) => [$k['tiket'] + $k['diam'] > 0 ? 0 : 1, -$k['poin'], $k['nama']])
            : $papan->sortBy(fn (array $k) => [$k['rata_detik'] ?? INF, $k['nama']])->when($poldaId === null, fn ($p) => $p->take(10)))
            ->values();
    }

    /**
     * Satuan dan leluhurnya dari `path` ("/1/5/12/"), mulai dari yang paling dekat.
     *
     * @return list<int>
     */
    private function idPath(Satuan $satuan): array
    {
        return array_values(array_map('intval', array_filter(explode('/', (string) $satuan->path))));
    }

    private function satuanTingkat(Satuan $satuan, array $jenisTingkat, \Illuminate\Support\Collection $semua): ?Satuan
    {
        foreach (array_reverse($this->idPath($satuan)) as $id) {
            $leluhur = $semua->get($id);
            if ($leluhur !== null && in_array($leluhur->jenis, $jenisTingkat, true)) {
                return $leluhur;
            }
        }

        return null;
    }

    private function labelPeriode(Carbon $awal, Carbon $akhir, bool $sebulan): string
    {
        if ($sebulan) {
            return $awal->copy()->locale('id')->isoFormat('MMMM Y');
        }

        $dari = $awal->copy()->locale('id')->isoFormat('D MMM Y');
        $sampai = $akhir->copy()->locale('id')->isoFormat('D MMM Y');

        return $dari === $sampai ? $dari : $dari.' – '.$sampai;
    }

    public function spkt(Request $request)
    {
        $pengguna = $request->user();
        $cakupan = $this->cakupan->tiket($pengguna)->denganGambarSumber();
        $aktif = (clone $cakupan)->whereIn('status', [StatusTiket::Terkirim->value, StatusTiket::DalamPenanganan->value]);
        $cari = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $statusSaring = in_array($request->query('status'), [StatusTiket::Terkirim->value, StatusTiket::DalamPenanganan->value], true) ? $request->query('status') : null;
        $tiket = $this->cariTiket(clone $aktif, $cari)->when($statusSaring, fn ($q) => $q->where('status', $statusSaring))
            ->with('satuanTujuan:id,nama')->orderBy('sla_batas_at')->orderByDesc('id')->paginate(20)->withQueryString();

        $idTerpilih = $request->integer('tiket');
        $terpilih = $idTerpilih
            ? (clone $aktif)->with(['satuanTujuan:id,nama'])->whereKey($idTerpilih)->first()
            : null;
        $terpilih ??= $tiket->first();
        $terpilih?->loadMissing(['satuanTujuan:id,nama']);

        // Tombol "Mulai penanganan" hanya untuk tiket yang hak TiketMulai-nya berlaku (cek yang sama dengan TiketService::ubahStatus).
        $bisaMulai = collect($tiket->items())->push($terpilih)->filter()->unique('id')
            ->filter(fn ($t) => $this->tiket->boleh($pengguna, $t, Hak::TiketMulai))->pluck('id')->all();

        return view('spkt', [
            'tiket' => $tiket,
            'cari' => $cari,
            'statusSaring' => $statusSaring,
            'jumlahTerkirim' => (clone $aktif)->where('status', StatusTiket::Terkirim->value)->count(),
            'jumlahDalam' => (clone $aktif)->where('status', StatusTiket::DalamPenanganan->value)->count(),
            'jumlahValidasi' => (clone $cakupan)->where('status', StatusTiket::MenungguValidasi->value)->count(),
            'jumlahLewat' => (clone $aktif)->where('sla_batas_at', '<', now())->count(),
            'slaJam' => (int) app(ParameterService::class)->nilai('sla_jam'),
            'terpilih' => $terpilih,
            'bisaMulai' => $bisaMulai,
            'modePantau' => ! $pengguna->punyaHak(Hak::TiketMulai),
            'bolehKonfigurasi' => $pengguna->punyaPeran(PeranKode::SuperAdmin),
            'waPesan' => \App\Models\WaPesan::with(['nomor.satuan:id,nama', 'tiket:id,nomor'])
                ->whereIn('wa_nomor_id', \App\Models\WaNomor::whereIn('satuan_id', $this->cakupan->satuan($pengguna)->select('id'))->select('id'))
                ->orderByDesc('diterima_pada')->limit(20)->get(),
            'bolehDaftarWa' => $this->cakupan->bolehKelolaWa($pengguna),
            'waNomor' => $this->cakupan->bolehKelolaWa($pengguna) ? \App\Models\WaNomor::with('satuan:id,nama')->whereIn('satuan_id', $this->cakupan->satuanKelolaWa($pengguna)->select('id'))->orderBy('id')->get() : collect(),
            'satuanWa' => $this->cakupan->bolehKelolaWa($pengguna) ? $this->cakupan->satuanKelolaWa($pengguna)->where('aktif', true)->orderBy('nama')->get(['id', 'nama']) : collect(),
            'waAktif' => filled(config('wa.rahasia')),
        ]);
    }

    /** Cari nomor atau ringkasan tiket; sama dengan pencarian di daftar Tiket. */
    private function cariTiket(\Illuminate\Database\Eloquent\Builder $q, string $cari): \Illuminate\Database\Eloquent\Builder
    {
        return $q->when($cari !== '', fn ($w) => $w->where(fn ($x) => $x->whereMengandung('nomor', $cari)->orWhereMengandung('ringkasan', $cari)));
    }

    public function mulaiPenanganan(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        $this->tiket->ubahStatus($tiket, $request->user(), StatusTiket::DalamPenanganan);

        return redirect('/spkt')->with('status', 'Penanganan dimulai.');
    }

    /**
     * Tiket yang terlambat penanganan dan belum tertangani. Terlambat penanganan masuk eskalasi Polda;
     * lewat 2× batas penanganan masuk eskalasi Mabes (PRD revisi, rantai eskalasi).
     */
    public function eskalasi(Request $request)
    {
        $pengguna = $request->user();
        $parameter = app(ParameterService::class);
        $sla = (int) $parameter->nilai('sla_jam');
        $peringatanMenit = (int) $parameter->nilai('sla_peringatan_menit');

        $cakupan = $this->cakupan->tiket($pengguna);
        $dasar = (clone $cakupan)
            ->whereNotIn('status', StatusTiket::nilaiSelesai())
            ->where('sla_batas_at', '<', now());
        $batasDuaSla = now()->subHours($sla);
        $cari = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $tiket = $this->cariTiket(clone $dasar, $cari)
            ->with('satuanTujuan:id,nama')->orderBy('sla_batas_at')->orderByDesc('id')->paginate(20)->withQueryString();

        $idTerpilih = $request->integer('tiket');
        $terpilih = $idTerpilih
            ? (clone $dasar)->with('satuanTujuan:id,nama')->whereKey($idTerpilih)->first()
            : null;
        $terpilih ??= (clone $dasar)->with('satuanTujuan:id,nama')->orderBy('sla_batas_at')->orderByDesc('id')->first();

        // Akan terlambat penanganan: belum tertangani, batas belum lewat, dan jatuh dalam jendela peringatan.
        $akanLewat = (clone $cakupan)
            ->whereNotIn('status', StatusTiket::nilaiSelesai())
            ->whereBetween('sla_batas_at', [now(), now()->addMinutes($peringatanMenit)]);

        $eskalasi = app(\App\Services\Eskalasi\EskalasiService::class);
        $daftarAkanLewat = (clone $akanLewat)->with('satuanTujuan:id,nama,path')->orderBy('sla_batas_at')->orderByDesc('id')->limit(4)->get();

        return view('eskalasi', [
            'tiket' => $tiket,
            'cari' => $cari,
            'sekarang' => now(),
            'batasDuaSla' => $batasDuaSla,
            'sla' => $sla,
            'peringatanMenit' => $peringatanMenit,
            'jumlahLewat' => (clone $dasar)->count(),
            'jumlahAkanLewat' => (clone $akanLewat)->count(),
            'daftarAkanLewat' => $daftarAkanLewat,
            'bisaDiingatkan' => $daftarAkanLewat->filter(fn (Tiket $t) => $eskalasi->bolehMenindak($t, $pengguna))->pluck('id'),
            'tiketTerdekat' => $terpilih ? null : (clone $cakupan)->whereNotIn('status', StatusTiket::nilaiSelesai())->whereNotNull('sla_batas_at')
                ->where('sla_batas_at', '>=', now())->with('satuanTujuan:id,nama')->orderBy('sla_batas_at')->first(),
            'terpilih' => $terpilih,
            'riwayat' => $terpilih ? TiketEskalasi::where('tiket_id', $terpilih->id)->orderBy('waktu')->get() : collect(),
            'bolehEskalasi' => $terpilih && $eskalasi->bolehMenindak($terpilih, $pengguna),
            'bolehAmbilAlih' => $terpilih && $this->tiket->boleh($pengguna, $terpilih, Hak::EskalasiAmbilAlih),
        ]);
    }

    public function rekapPenanganan(Request $request)
    {
        $f = \App\Services\Laporan\RekapPenanganan::filter($request);
        $svc = app(\App\Services\Laporan\RekapPenanganan::class);
        $user = $request->user();
        $nama = 'sas-rekap-penanganan-'.($f['periode'] === 'bulanan' ? $f['bulan']->format('Y-m') : $f['tanggal']->format('Y-m-d'));

        if ($request->query('unduh') === 'pdf') {
            // DomPDF memakai ±1 MB per baris, jadi dirender per 50 baris ke satu dokumen (tiap potongan mulai di halaman
            // baru) supaya memori tidak tumbuh mengikuti jumlah baris. 5.000 baris ±1.400 halaman, sekitar setengah menit.
            ini_set('memory_limit', '512M');
            set_time_limit(300);
            $hasil = $svc->data($user, $f, \App\Services\Ekspor\EksporExcel::BATAS_BARIS);
            $bagian = $hasil['baris']->chunk(50)->values()->all() ?: [collect()];
            $pdf = $kanvas = null;
            foreach ($bagian as $i => $potongan) {
                $p = app('dompdf.wrapper');
                if ($kanvas === null) {
                    $p->setPaper('a4', 'landscape');
                } else {
                    $kanvas->new_page();
                    $p->getDomPDF()->setCanvas($kanvas);
                }
                $p->loadView('laporan.penanganan-pdf', ['hasil' => $hasil, 'potongan' => $potongan, 'mulai' => $i * 50, 'akhir' => $i === count($bagian) - 1])->render();
                $pdf ??= $p;
                $kanvas ??= $p->getDomPDF()->getCanvas();
            }

            return $pdf->download($nama.'.pdf')->header('Cache-Control', 'private, no-store');
        }
        if ($request->query('unduh') === 'xlsx') {
            $hasil = $svc->data($user, $f, \App\Services\Ekspor\EksporExcel::BATAS_BARIS);

            return response(app(\App\Services\Ekspor\EksporExcel::class)->penanganan($hasil), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$nama.'.xlsx"',
            ]);
        }

        return view('laporan.penanganan', [
            'f' => $f,
            'hasil' => $svc->data($user, $f, 200),
            'wilayahFilter' => app(\App\Services\Wilayah\FilterWilayah::class)->siapkan($user, $f['polda'], $f['wilayah']),
        ]);
    }

    public function laporan(Request $request)
    {
        $bolehRekap = \App\Services\Rekap\RekapBulanan::bolehLihat($request->user());
        $rekap = $bolehRekap ? RekapBulanan::whereNull('satuan_id')->orderByDesc('periode')->get() : collect();
        // Pratinjau selalu dihitung langsung dari data bulan yang dipilih (bawaan bulan berjalan), supaya angka
        // pengambilan dan bulan berjalan tampil walau rekap lama disusun sebelum kolomnya ada.
        $bulanIni = CarbonImmutable::now('Asia/Jakarta')->startOfMonth();
        $bulan = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', $request->teks('bulan'), 'Asia/Jakarta'), null, false);
        $bulan = $bulan && $bulan->lte($bulanIni) && $bulan->gte($bulanIni->subMonths(12)) ? $bulan : $bulanIni;
        $rekapBulan = $rekap->firstWhere('periode', $bulan->format('Y-m'));

        return view('laporan', [
            'bolehRekap' => $bolehRekap,
            'rekap' => $rekap,
            'rekapBulan' => $rekapBulan,
            'jumlahRekap' => $rekap->count(),
            'periodeTerakhir' => $bulan->format('Y-m'),
            'bulanBerjalan' => $bulan->equalTo($bulanIni),
            // Tahun pertama yang punya data; pilihan tahun di halaman Laporan mulai dari sini dan bertambah sendiri.
            'tahunAwal' => (int) substr((string) (\App\Models\SumberKonten::min('diambil_pada') ?? $bulanIni), 0, 4),
            'ringkasan' => $bolehRekap ? app(\App\Services\Rekap\RekapBulanan::class)->ringkasanBulan($bulan) : null,
            // Pemakaian kredit pengambilan data hanya diketahui untuk siklus tagihan yang sedang berjalan.
            'kreditApify' => $bulan->equalTo($bulanIni) ? \Illuminate\Support\Facades\Cache::store('database')->get(\App\Console\Commands\SnapshotPemakaianApifyCommand::KUNCI_CACHE) : null,
            'penyusun' => $rekapBulan?->dibuat_oleh ? Pengguna::find($rekapBulan->dibuat_oleh)?->nama : null,
            'operator' => \App\Services\Rekap\RekapBulanan::bolehSusun($request->user()),
            // Pilihan filter Polda untuk Laporan aduan: Polda dalam cakupan pengguna (satu Polda berarti tanpa pilihan).
            'poldaPilihan' => ($cakupan = $request->user()->perananAktif()->first()?->cakupan) instanceof Satuan
                ? Satuan::query()->denganTurunan($cakupan)->where('jenis', 'polda')->where('aktif', true)->orderBy('nama')->get(['id', 'nama'])
                : collect(),
        ]);
    }

    /**
     * Halaman ini hanya untuk dilihat: parameter dari config, riwayat pengambilan konten, dan kata kunci.
     * Tidak mengubah konfigurasi apa pun (perubahan lewat Admin > Konfigurasi).
     */
    /** Pengaturan akun pribadi (profil, zona waktu, sandi, peran). Pengaturan sistem ada di Sistem › Pengambilan data dan tab lain. */
    public function pengaturan(Request $request)
    {
        return view('pengaturan', ['pengguna' => $request->user()]);
    }

    /** Sistem › Pengambilan data: jadwal, status sumber, pengambilan manual, kredit, dan data yang masuk. */
    public function pengambilan(Request $request, string $bagian = 'status')
    {
        $pengguna = $request->user();
        abort_unless($pengguna->punyaHak(Hak::AdminKonfigurasi) || $pengguna->punyaHak(Hak::PengambilanManual), 403);
        $superAdmin = $pengguna->punyaPeran(\App\Enums\PeranKode::SuperAdmin);
        $sekarang = now('Asia/Jakarta');

        // Jumlah per tanggal WIB dan platform dihitung di basis data, bukan memuat semua postingan seminggu.
        // Per tanggal masuk sistem (created_at), bukan tanggal terbit postingan.
        $tanggalWib = \App\Support\Zona::tanggalWibSql('created_at');
        $harian = SumberKonten::query()
            ->where('created_at', '>=', $sekarang->copy()->subDays(6)->startOfDay()->utc())
            ->toBase()->selectRaw("{$tanggalWib} as tanggal, platform, count(*) as jumlah")->groupByRaw("{$tanggalWib}, platform")->get()
            ->groupBy('tanggal');
        $tren = [];
        for ($hari = 6; $hari >= 0; $hari--) {
            $tanggal = $sekarang->copy()->subDays($hari)->toDateString();
            $tren[$tanggal] = (int) ($harian->get($tanggal)?->sum('jumlah') ?? 0);
        }

        // Rincian per platform tiap hari untuk keterangan saat batang grafik disorot.
        $trenPlatform = collect($tren)->map(fn ($n, string $tanggal) => \App\Enums\Platform::urutkan(($harian->get($tanggal) ?? collect())->pluck('jumlah', 'platform')->map(fn ($j) => (int) $j)))->all();

        $siklus = $harian->map(fn ($grup, string $kunci) => [
            'kunci' => $kunci,
            'tanggal' => Carbon::parse($kunci, 'Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY'),
            'data' => (int) $grup->sum('jumlah'),
            'platform' => $grup->pluck('platform')->unique()->count(),
        ])
            ->sortKeysDesc()
            ->values();

        $platform = SumberKonten::query()
            ->selectRaw('platform, count(*) as jumlah')
            ->groupBy('platform')
            ->pluck('jumlah', 'platform')
            ->pipe(fn ($c) => collect(\App\Enums\Platform::urutkan($c)));

        $terakhir = SumberKonten::query()->max('diambil_pada');
        $siklusTerakhir = Cache::get(IngestKontenCommand::KUNCI_HEARTBEAT);

        return view('admin.pengambilan', [
            'bagian' => $bagian,
            'pengguna' => $pengguna,
            'superAdmin' => $superAdmin,
            'parameter' => $pengguna->punyaHak(Hak::AdminParameter) ? app(ParameterService::class)->daftar() : [],
            'aktor' => (array) config('services.apify.aktor', []),
            'batasBulanan' => app(\App\Services\Ingesti\PerkiraanKredit::class)->bulanIni()['batas'] ?? null, // batas akun pengambilan data yang berlaku
            'batasActor' => \App\Support\Token::dariUsd(app(ParameterService::class)->nilai('apify_batas_per_run_usd')),
            'driverSumber' => (string) config('ews.sumber.driver'),
            'jadwalApifyProduksi' => app()->isProduction(),
            'bolehKendali' => $pengguna->punyaHak(Hak::AdminKonfigurasi),
            'izinSumber' => app(KendaliPengambilan::class)->daftarIzin(),
            'riwayatAmbil' => PengambilanLog::orderByDesc('id')->limit(10)->get(),
            'intervalApify' => app(JadwalApify::class)->interval(),
            'intervalMenitApify' => app(JadwalApify::class)->intervalMenit(),
            'irama24Jam' => app(\App\Services\Ingesti\StatusPengambilan::class)->irama24Jam(),
            'statusAi' => app(\App\Services\Ingesti\StatusPengambilan::class)->statusAi(),
            'minimumIntervalApify' => app(JadwalApify::class)->minimum(),
            'siklusTerakhir' => is_string($siklusTerakhir) ? Carbon::parse($siklusTerakhir)->setTimezone('Asia/Jakarta') : null,
            'terakhirWaktu' => $terakhir ? Carbon::parse($terakhir, 'UTC')->setTimezone('Asia/Jakarta') : null,
            'siklus' => $siklus,
            'tren' => $tren,
            'trenPlatform' => $trenPlatform,
            'maksTren' => max(1, max($tren)),
            'platform' => $platform,
            'totalPlatform' => (int) $platform->sum(),
            'statusSumber' => app(KendaliPengambilan::class)->statusSumber(),
            'scrapNow' => $request->user()->punyaHak(Hak::PengambilanManual) ? [
                'aktif' => config('ews.sumber.driver') === 'apify',
                'menunggu' => app(\App\Services\Ingesti\PenarikanSegera::class)->sibuk(),
            ] : null,
            'dataHistoris' => $request->user()->punyaHak(Hak::PengambilanManual) ? [
                'aktif' => config('ews.sumber.driver') === 'apify' && ($sumberHistoris = collect(app(ApifySumberKonten::class)->platformHistorisTersedia())->filter(app(KendaliPengambilan::class)->aktif(...)))->isNotEmpty(),
                'platform' => $sumberHistoris ?? collect(),
                'kataKunci' => KataKunci::query()->where('aktif', true)->orderBy('kata')->get(['id', 'kata']),
                'menunggu' => Cache::get(IngestKontenCommand::KUNCI_HISTORIS),
            ] : null,
        ]);
    }

    public function scrapNow(Request $request): RedirectResponse
    {
        // Specific: satu frasa yang diketik, dicari sekali lewat jalur satu kata kunci. Hanya Super Admin dan Owner;
        // izin Ambil data per akun tidak mencakupnya.
        if ($request->input('jenis') === 'specific') {
            abort_unless($request->user()->punyaPeran(PeranKode::SuperAdmin), 403, 'Ambil data Specific hanya untuk Super Admin dan Owner.');
            $khusus = KataKunci::frasaKhusus($request->input('kata'), $request->user()->id);
            if ($khusus === null) {
                return back(fallback: '/topik')->with('status', 'Isi konten yang dicari, 3 sampai 80 huruf.');
            }

            return $this->antrekanScrapNow($request, null, $khusus);
        }
        // Tautan: postingan yang tautannya ditempel dibaca langsung, tanpa pencarian kata. Sama seperti Specific, hanya Super Admin dan Owner.
        if ($request->input('jenis') === 'tautan') {
            abort_unless($request->user()->punyaPeran(PeranKode::SuperAdmin), 403, 'Ambil dari tautan hanya untuk Super Admin dan Owner.');
            $daftar = collect(preg_split('/\s+/', (string) $request->input('tautan'), -1, PREG_SPLIT_NO_EMPTY))->unique()->values();
            $kembali = fn (string $pesan) => back(fallback: '/topik')->with('status', $pesan);
            if ($daftar->isEmpty() || $daftar->count() > self::TAUTAN_MAKS) {
                return $kembali('Tempel 1 sampai '.self::TAUTAN_MAKS.' tautan postingan, satu per baris.');
            }
            $asing = $daftar->first(fn (string $url) => mb_strlen($url) > 500 || Platform::dariTautan($url) === null);
            if ($asing !== null) {
                return $kembali('Tautan ini bukan postingan TikTok, Instagram, Facebook, YouTube, X, atau Threads: '.\Illuminate\Support\Str::limit($asing, 80));
            }

            return $this->antrekanScrapNow($request, null, KataKunci::tautan($request->user()->id), tautan: $daftar->groupBy(fn (string $url) => Platform::dariTautan($url)->value)->map(fn ($url) => $url->values()->all())->all());
        }

        return $this->antrekanScrapNow($request, null);
    }

    /** Paling banyak tautan sekali kirim: satu run per platform, jadi biayanya kecil dan terduga. */
    public const TAUTAN_MAKS = 10;

    public function ambilDataHistoris(Request $request, KendaliPengambilan $kendali): RedirectResponse
    {
        abort_unless($request->user()->punyaHak(Hak::PengambilanManual), 403, 'Peran Anda tidak boleh menjalankan pengambilan manual.');
        abort_unless(config('ews.sumber.driver') === 'apify', 409, 'Pengambilan data lama belum aktif.');

        $apify = app(ApifySumberKonten::class);
        $platformTersedia = collect($apify->platformHistorisTersedia())
            ->filter($kendali->aktif(...))->map(fn (Platform $platform) => $platform->value)->values()->all();
        abort_if($platformTersedia === [], 409, 'Belum ada sumber data aktif yang bisa mengambil data lama menurut tanggal.');

        $idAktif = KataKunci::query()->where('aktif', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $data = $request->validate([
            'kata_kunci_ids' => ['required', 'array', 'min:1'],
            'kata_kunci_ids.*' => ['required', Rule::in(array_merge(['semua'], $idAktif))],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['required', Rule::in(array_merge(['semua'], $platformTersedia))],
            'rentang' => ['required', Rule::in(['minggu_lalu', 'bulan_lalu', 'khusus'])],
            'mulai' => ['exclude_unless:rentang,khusus', 'required', 'date_format:Y-m-d'],
            'sampai' => ['exclude_unless:rentang,khusus', 'required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ]);

        $sekarang = CarbonImmutable::now('Asia/Jakarta');
        if ($data['rentang'] === 'minggu_lalu') {
            $mulai = $sekarang->startOfWeek(Carbon::MONDAY)->subWeek()->startOfDay();
            $sampai = $sekarang->startOfWeek(Carbon::MONDAY)->subDay()->endOfDay();
        } elseif ($data['rentang'] === 'bulan_lalu') {
            $mulai = $sekarang->startOfMonth()->subMonth()->startOfDay();
            $sampai = $sekarang->startOfMonth()->subDay()->endOfDay();
        } else {
            $mulai = CarbonImmutable::createFromFormat('!Y-m-d', $data['mulai'], 'Asia/Jakarta');
            $sampai = CarbonImmutable::createFromFormat('!Y-m-d', $data['sampai'], 'Asia/Jakarta')->endOfDay();
            if ($mulai->greaterThan($sampai) || $mulai->toDateString() >= $sekarang->toDateString() || $sampai->toDateString() >= $sekarang->toDateString()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['sampai' => 'Pilih tanggal yang sudah lewat. Tanggal akhir tidak boleh sebelum tanggal mulai.']);
            }
        }

        // "Semua" memperluas ke seluruh kata kunci aktif / sumber historis yang tersedia saat permintaan dibuat.
        $idKata = in_array('semua', $data['kata_kunci_ids'], true) ? $idAktif : array_values(array_unique($data['kata_kunci_ids']));
        $idKata = array_map('intval', $idKata);
        if ($idKata === []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['kata_kunci_ids' => 'Belum ada kata kunci aktif yang bisa dipilih.']);
        }
        $platforms = in_array('semua', $data['platforms'], true) ? $platformTersedia : array_values(array_unique($data['platforms']));

        if (! Cache::add(IngestKontenCommand::KUNCI_HISTORIS, [
            'kata_kunci_ids' => $idKata,
            'platforms' => $platforms,
            'mulai' => $mulai->toDateString(),
            'sampai' => $sampai->toDateString(),
            'diminta_oleh' => $request->user()->getKey(),
        ], now()->addHours(3))) {
            return back()->with('status', 'Sudah ada permintaan data lama yang menunggu.');
        }

        app(\App\Services\Audit\AuditLogger::class)->catat($request->user(), 'ingest.historis', 'pengaturan', null, null, [
            'kata_kunci_ids' => $idKata, 'platforms' => $platforms,
            'mulai' => $mulai->toDateString(), 'sampai' => $sampai->toDateString(),
        ]);

        $pesan = app(PemicuWorkflow::class)->picu()
            ? 'Permintaan data lama sudah dicatat. Data belum diambil.'
            : 'Permintaan data lama sudah dicatat dan menunggu pengambilan berikutnya.';

        return back()->with('status', $pesan);
    }

    /** Ambil data sekarang untuk satu isu: hanya mengambil data kata kunci isu tersebut. */
    public function scrapNowIsu(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->punyaHak(Hak::PengambilanManual), 403, 'Peran Anda tidak boleh menjalankan Ambil data sekarang.');
        $isu = app(\App\Services\Wilayah\CakupanTiket::class)->isu($request->user())->whereKey($id)->firstOrFail();
        abort_unless($isu->kata_kunci_id && $isu->kataKunci?->aktif, 422, 'Data ini tidak punya kata kunci aktif untuk diambil ulang.');

        return $this->antrekanScrapNow($request, $isu);
    }

    /** Mention base: cari postingan yang menyebut akun resmi, untuk Mabes dan semua Polda atau satu Polda. */
    public function ambilMention(Request $request, KendaliPengambilan $kendali): RedirectResponse
    {
        abort_unless($request->user()->punyaHak(Hak::PengambilanManual), 403, 'Peran Anda tidak boleh menjalankan Ambil data sekarang.');
        $data = $request->validate([
            'cakupan' => ['required', Rule::in(['semua', 'polda'])],
            'polda' => ['exclude_unless:cakupan,polda', 'required', 'string', Rule::exists('satuan', 'kode')->where('jenis', 'polda')],
            'platform' => ['nullable', 'string'],
        ]);
        $polda = $data['cakupan'] === 'polda' ? $data['polda'] : null;
        $platform = in_array($data['platform'] ?? null, [null, '', 'semua'], true) ? null : $data['platform'];
        // Platform harus punya akun resmi untuk pilihan ini dan sedang aktif.
        if ($platform !== null) {
            $punyaAkun = collect(\App\Services\Ingesti\GiliranPlatform::akunMentionManual($polda))->contains(fn (array $a) => $a[0] === $platform);
            $enum = Platform::tryFrom($platform);
            if (! $punyaAkun || ! $enum || ! $kendali->aktif($enum)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['platform' => 'Platform ini tidak punya akun resmi aktif untuk pilihan tersebut.']);
            }
        }
        $kata = KataKunci::query()->where('kelompok', 'Sistem')->where('kata', config('ews.mention.kata'))->first();
        if (! $kata) {
            return redirect('/ambil-data/mention')->with('status', 'Pencarian mention belum disiapkan di Master data.');
        }

        return $this->antrekanScrapNow($request, null, $kata, ['polda' => $polda, 'platform' => $platform]);
    }

    /**
     * $khusus: frasa Specific; $isu: ambil ulang satu data; $mention (['polda' => kode|null, 'platform' => kode|null]): kata kunci Mention base;
     * $tautan ([kode platform => [url]]): postingan yang dibaca langsung dari tautannya. Semuanya kosong berarti satu putaran semua kata kunci.
     */
    private function antrekanScrapNow(Request $request, ?\App\Models\Isu $isu, ?KataKunci $khusus = null, ?array $mention = null, ?array $tautan = null): RedirectResponse
    {
        $idKata = $khusus?->id ?? $isu?->kata_kunci_id;
        $kembali = fn () => $mention ? redirect('/ambil-data/mention') : back(fallback: '/topik');
        abort_unless($request->user()->punyaHak(Hak::PengambilanManual), 403, 'Peran Anda tidak boleh menjalankan Ambil data sekarang.');
        abort_unless(config('ews.sumber.driver') === 'apify', 409, 'Pengambilan data belum aktif.');
        if (app(\App\Services\Ingesti\PenarikanSegera::class)->sisaHariIni() === 0) {
            return $kembali()->with('status', \App\Services\Ingesti\PenarikanSegera::pesanHabis());
        }

        // Siklus lain yang sedang berjalan dipotong; permintaan yang masih menunggu tetap satu (penanda di bawah).
        if (app(\App\Services\Ingesti\PenarikanSegera::class)->langsung()) {
            app(\App\Services\Ingesti\AmbilCepat::class)->potongYangBerjalan();
        }
        // Permintaan lama yang tidak pernah dijalankan (workflow-nya dibatalkan) diganti permintaan baru.
        if (app(\App\Services\Ingesti\PenarikanSegera::class)->permintaanBasi()) {
            Cache::forget(IngestKontenCommand::KUNCI_MANUAL);
        }
        // Nilai penanda = waktu permintaan, supaya permintaan yang tidak kunjung dijalankan bisa dikenali basi.
        if (! Cache::add(IngestKontenCommand::KUNCI_MANUAL, now()->toIso8601String(), now()->addMinutes(app(\App\Services\Ingesti\PenarikanSegera::class)->langsung() ? \App\Services\Ingesti\PenarikanSegera::BATAS_MENIT : 150))) {
            return $kembali()->with('status', 'Permintaan Ambil data sekarang sudah menunggu.');
        }

        Cache::put(IngestKontenCommand::KUNCI_MANUAL_DIMINTA, ['waktu' => now()->toIso8601String(), 'kata_kunci_id' => $idKata], now()->addHours(3));
        $idKata ? Cache::put(IngestKontenCommand::KUNCI_MANUAL_KATA, $idKata, now()->addMinutes(150)) : Cache::forget(IngestKontenCommand::KUNCI_MANUAL_KATA);
        Cache::forget(IngestKontenCommand::KUNCI_MANUAL_HASIL); // hasil frasa sebelumnya bukan milik permintaan ini
        // Tanpa penanda ini putaran manual biasa tidak boleh berubah jadi pencarian mention.
        $mention ? Cache::put(IngestKontenCommand::KUNCI_MANUAL_MENTION, $mention, now()->addMinutes(150)) : Cache::forget(IngestKontenCommand::KUNCI_MANUAL_MENTION);
        // Sama seperti mention: tanpa penanda ini putaran manual tidak boleh berubah jadi pembacaan tautan.
        $tautan ? Cache::put(IngestKontenCommand::KUNCI_MANUAL_TAUTAN, $tautan, now()->addMinutes(150)) : Cache::forget(IngestKontenCommand::KUNCI_MANUAL_TAUTAN);
        app(\App\Services\Audit\AuditLogger::class)->catat($request->user(), 'ingest.scrap_now', $isu ? 'isu' : 'pengaturan', $isu?->id, null,
            $mention ? ['mention' => $mention['polda'] ?? 'semua', 'platform' => $mention['platform'] ?? 'semua']
                : ($tautan ? ['tautan' => array_merge(...array_values($tautan))] : ($khusus ? ['kata' => $khusus->kata] : null)));

        $penarikan = app(\App\Services\Ingesti\PenarikanSegera::class);
        if ($penarikan->langsung()) {
            // Berjalan setelah respons terkirim; halaman memantau statusnya dan memuat ulang saat selesai.
            app()->terminating(fn () => $penarikan->jalankan());

            $respons = $kembali()->with('status', 'Menarik data terbaru sekarang. Halaman diperbarui otomatis setelah selesai.');
            // Panjang isi pasti agar browser menutup permintaan sekarang, bukan setelah siklus selesai.
            $respons->headers->set('Content-Length', (string) strlen((string) $respons->getContent()));

            return $respons;
        }

        return $kembali()->with('status', app(PemicuWorkflow::class)->picu()
            ? 'Permintaan Ambil data sekarang sudah dicatat dan pengambilan sudah dimulai.'
            : 'Permintaan Ambil data sekarang sudah dicatat.');
    }

    /** Status Ambil data sekarang untuk dipantau halaman: true selama permintaan menunggu atau siklus berjalan. */
    public function statusScrapNow(Request $request): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->punyaHak(Hak::PengambilanManual), 403);

        // Hanya permintaan Sekali ambil: pengambilan lain yang berjalan tidak menahan laporannya.
        $sibuk = app(\App\Services\Ingesti\PenarikanSegera::class)->manual();
        $diminta = Cache::get(IngestKontenCommand::KUNCI_MANUAL_DIMINTA);
        // Penanda KUNCI_MANUAL dihapus saat siklus mulai; salinan terpisah menjaga waktu permintaan tetap terbaca untuk laporan.
        $waktuIso = is_string($manual = Cache::get(IngestKontenCommand::KUNCI_MANUAL)) ? $manual : ($diminta['waktu'] ?? null);
        $waktu = $waktuIso ? Carbon::parse($waktuIso)->setTimezone(config('app.timezone')) : null;
        $idKata = Cache::get(IngestKontenCommand::KUNCI_MANUAL_KATA) ?? ($diminta['kata_kunci_id'] ?? null);
        $laporan = null;
        $log = (! $sibuk && $waktu) ? \App\Models\PengambilanLog::where('pemicu', 'manual')->where('mulai', '>=', $waktu)->latest('mulai')->first() : null;
        // Hanya postingan pengambilan ini: ambil cepat yang memotongnya menulis asal 'cepat', dan yang masuk setelah log ditutup milik pengambilan berikutnya.
        // shortcut: dua Sekali ambil berurutan sama-sama tanpa asal, jadi hanya dipisah waktu tutup log; beri penanda per siklus di postingan bila perlu persis.
        $milik = fn () => \App\Models\SumberKonten::where('created_at', '>=', $waktu)
            ->where(fn ($q) => $q->whereNull('asal')->orWhere('asal', '!=', 'cepat'))
            ->when($log?->selesai, fn ($q, $selesai) => $q->where('created_at', '<=', $selesai));
        $masuk = $waktu ? $milik()->count() : 0;
        if ($log) {
            $platform = collect($log->per_platform ?? []);
            $masukPlatform = $milik()->selectRaw('platform, count(*) as n')->groupBy('platform')->pluck('n', 'platform');
            $mulai = Carbon::parse($log->mulai)->setTimezone('Asia/Jakarta');
            $selesai = Carbon::parse($log->selesai ?? $log->mulai)->setTimezone('Asia/Jakarta');
            $laporan = [
                'mulai' => $mulai->format('H.i'), 'selesai' => $selesai->format('H.i'),
                'durasi_menit' => max(1, (int) round($mulai->diffInSeconds($selesai, true) / 60)),
                'status' => $log->status, 'baru' => (int) $log->baru, 'duplikat' => (int) $log->duplikat,
                'platform' => collect(\App\Enums\Platform::urutkan($masukPlatform))->map(fn ($n, $kode) => ['nama' => \App\Enums\Platform::label($kode), 'jumlah' => (int) $n])->values()->all(),
                'gagal' => $platform->filter(fn ($p) => (int) ($p['gagal'] ?? 0) > 0)->keys()->map(fn ($kode) => \App\Enums\Platform::label($kode))->values()->all(),
                'galat' => $log->galat ? \Illuminate\Support\Str::limit($log->galat, 120) : ($platform->pluck('galat')->filter()->first() ? \Illuminate\Support\Str::limit($platform->pluck('galat')->filter()->first(), 120) : null),
            ];
        }

        return response()->json([
            'sibuk' => $sibuk, 'masuk' => $masuk,
            // Dipotong ambil cepat: halaman berhenti memantau tanpa dialog laporan.
            'digantikan' => app(\App\Services\Ingesti\PenarikanSegera::class)->digantikan(),
            'kata' => $idKata ? KataKunci::find($idKata)?->kata : null,
            'laporan' => $laporan,
        ]);
    }

    public function simpanIzinSumber(Request $request, KendaliPengambilan $kendali): RedirectResponse
    {
        abort_unless($request->user()->punyaHak(Hak::AdminKonfigurasi), 403, 'Peran Anda tidak punya hak mengubah izin sumber.');
        $data = $request->validate([
            'platform' => ['required', Rule::enum(\App\Enums\Platform::class)],
            'aktif' => ['required', 'boolean'],
            'rujukan' => ['nullable', 'string', 'max:200'],
            'berlaku_sampai' => ['nullable', 'date_format:Y-m-d',
                ...($request->boolean('aktif') ? ['after_or_equal:'.now('Asia/Jakarta')->toDateString()] : [])],
        ], ['berlaku_sampai.after_or_equal' => 'Izin yang aktif tidak boleh berakhir sebelum hari ini. Perbarui tanggal berlaku atau pilih Nonaktif.']);

        $kendali->ubahIzin(\App\Enums\Platform::from($data['platform']), (bool) $data['aktif'], $data['rujukan'] ?? null,
            $data['berlaku_sampai'] ?? null, $request->user());

        return redirect('/admin/pengambilan#pg-sumber')->with('status', 'Izin sumber disimpan.');
    }

    public function simpanJadwalApify(Request $request, JadwalApify $jadwal): RedirectResponse
    {
        abort_unless($request->user()->punyaHak(Hak::AdminKonfigurasi), 403, 'Peran Anda tidak punya hak mengubah jadwal.');

        $data = $request->validate([
            'interval_jam' => ['required', 'integer', 'min:'.$jadwal->minimum(), 'max:24'],
        ]);

        try {
            $jadwal->simpan((int) $data['interval_jam'], (int) $request->user()->id);
        } catch (DomainException $exception) {
            return back()->with('galat', $exception->getMessage());
        }

        return redirect('/admin/pengambilan#pg-scraping')->with('status', 'Jadwal pengambilan data disimpan.');
    }

    /** Pilihan filter Peta: tingkat isu (kode => label). */
    private const TINGKAT_PETA = ['rendah' => 'Rendah', 'sedang' => 'Sedang', 'tinggi' => 'Tinggi', 'kritis' => 'Kritis'];

    /** Pilihan filter Peta: sentimen konten (kode => label). */
    private const SENTIMEN_PETA = ['negatif' => 'Negatif', 'netral' => 'Netral', 'positif' => 'Positif'];

    /** Pilihan filter Peta: platform sumber konten (kode => label). */
    private const PLATFORM_PETA = [
        'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'threads' => 'Threads',
        'x' => 'X', 'youtube' => 'YouTube', 'media_online' => 'Media online',
    ];

    /** Sebaran posting unik per satuan dalam cakupan pengguna (Mabes: seluruh Indonesia). */
    public function peta(Request $request)
    {
        $pengguna = $request->user();
        $satuan = $this->cakupan->satuan($pengguna)->orderBy('path')->get(['id', 'kode', 'nama', 'jenis', 'path', 'lintang', 'bujur']);
        // Satuan tanpa koordinat tersimpan memakai perkiraan per kode (misalnya ibu kota provinsi untuk Polda).
        $satuan->each(function (Satuan $item) {
            $item->lintang ??= Satuan::KOORDINAT[$item->kode][0] ?? null;
            $item->bujur ??= Satuan::KOORDINAT[$item->kode][1] ?? null;
        });

        $filter = $this->filterPeta($request);
        $opsiPolda = $satuan->where('jenis', 'polda')->values();
        $satuan = $this->batasiPolda($satuan, $filter['polda']);
        $ids = $satuan->pluck('id');
        $filterAktif = collect($filter)->filter(fn ($nilai) => $nilai !== null)->isNotEmpty();

        // Satu sumber konten dapat terkait ke beberapa isu/kata kunci. DISTINCT mencegah
        // penggandaan dalam tiap satuan dan total provinsi ketika agregasi melewati sebutan.
        $mentionPeta = fn () => $this->filterMentionPeta(
            DB::table('mention')
                ->join('isu', 'isu.id', '=', 'mention.isu_id')
                ->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
                ->whereIn('isu.satuan_wilayah_id', $ids)
                ->when(! $this->cakupan->isuNasional($pengguna), fn ($q) => $q->whereIn('isu.id', $this->cakupan->isu($pengguna)->select('isu.id'))),
            $filter,
        );
        $postingan = $mentionPeta()
            ->selectRaw('isu.satuan_wilayah_id as satuan_id, count(distinct sumber_konten.id) as jumlah')
            ->groupBy('isu.satuan_wilayah_id')
            ->pluck('jumlah', 'satuan_id');
        $totalPostingan = (int) $mentionPeta()->distinct()->count('sumber_konten.id');
        // Isu tanpa wilayah tidak bisa dipetakan; jumlahnya disebut agar angka peta tidak tampak hilang.
        $tanpaWilayah = $filter['polda'] !== null ? 0 : (int) $this->filterMentionPeta(
            DB::table('mention')
                ->join('isu', 'isu.id', '=', 'mention.isu_id')
                ->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
                ->whereNull('isu.satuan_wilayah_id')
                ->when(! $this->cakupan->isuNasional($pengguna), fn ($q) => $q->whereIn('isu.id', $this->cakupan->isu($pengguna)->select('isu.id'))),
            $filter,
        )->distinct()->count('sumber_konten.id');
        $barisMetrikPostingan = $mentionPeta()
            ->selectRaw('isu.satuan_wilayah_id as satuan_id, sumber_konten.id as sumber_id, sumber_konten.platform, sumber_konten.jumlah_suka, sumber_konten.jumlah_komentar')
            ->distinct()
            ->get();
        $ringkasMetrik = function ($baris): array {
            $suka = $baris->whereNotNull('jumlah_suka');
            $komentar = $baris->whereNotNull('jumlah_komentar');

            return [
                'suka' => ['total' => $suka->isNotEmpty() ? (int) $suka->sum('jumlah_suka') : null, 'tercatat' => $suka->count()],
                'komentar' => ['total' => $komentar->isNotEmpty() ? (int) $komentar->sum('jumlah_komentar') : null, 'tercatat' => $komentar->count()],
                'postingan' => $baris->count(),
            ];
        };
        $metrikPerUnit = $barisMetrikPostingan->groupBy('satuan_id')->map($ringkasMetrik);
        $metrikProvinsi = $ringkasMetrik($barisMetrikPostingan->unique('sumber_id'));
        $postinganPlatform = $mentionPeta()
            ->selectRaw('isu.satuan_wilayah_id as satuan_id, sumber_konten.platform, count(distinct sumber_konten.id) as jumlah')
            ->groupBy('isu.satuan_wilayah_id', 'sumber_konten.platform')
            ->get()
            ->groupBy('satuan_id')
            ->map(fn ($baris) => $baris->mapWithKeys(fn ($item) => [$item->platform => (int) $item->jumlah]));

        // Tanpa filter tingkat, semua tingkat isu dihitung; label kartu menyebut tingkat yang aktif.
        $isu = $this->filterIsuPeta($this->cakupan->isu($pengguna)->whereIn('satuan_wilayah_id', $ids), $filter)
            ->selectRaw('satuan_wilayah_id, count(*) as jumlah')
            ->groupBy('satuan_wilayah_id')
            ->pluck('jumlah', 'satuan_wilayah_id');

        $tiketBuka = $this->tiketPetaQuery($pengguna, $ids, $filter)
            ->selectRaw('satuan_tujuan_id, count(*) as jumlah')
            ->groupBy('satuan_tujuan_id')
            ->pluck('jumlah', 'satuan_tujuan_id');
        $tiketLewat = $this->tiketPetaQuery($pengguna, $ids, $filter, true)
            ->selectRaw('satuan_tujuan_id, count(*) as jumlah')
            ->groupBy('satuan_tujuan_id')
            ->pluck('jumlah', 'satuan_tujuan_id');
        // Sesudah penanganan: tiket yang sudah tertangani, dengan filter yang sama.
        $filterAda = collect($filter)->contains(fn ($nilai) => $nilai !== null);
        $tiketSelesai = $this->cakupan->tiket($pengguna)->where('status', StatusTiket::Tertangani->value)
            ->whereIn('satuan_tujuan_id', $ids)
            ->when($filterAda, fn (Builder $q) => $q->whereIn('isu_id', $this->filterIsuPeta(Isu::query(), $filter)->select('isu.id')))
            ->selectRaw('satuan_tujuan_id, count(*) as jumlah')
            ->groupBy('satuan_tujuan_id')
            ->pluck('jumlah', 'satuan_tujuan_id');

        // Angka sebelum digulung dipakai untuk peringkat atensi tingkat Polres.
        $satuanMentah = $satuan;
        $angkaMentah = ['postingan' => $postingan, 'isu' => $isu, 'buka' => $tiketBuka, 'lewat' => $tiketLewat];

        // Tahap sekarang hanya Mabes dan Polda: angka satuan di bawah Polda digulung ke Polda induknya.
        $poldaSemua = $satuan->where('jenis', 'polda');
        // Penggulungan hanya untuk pengguna tingkat Mabes; pengguna Polda melihat Polres di bawahnya apa adanya.
        $levelMabes = $this->levelMabesPeta($pengguna);
        $keInduk = $satuan->mapWithKeys(fn (Satuan $item) => [
            $item->id => ! $levelMabes || in_array($item->jenis, ['mabes', 'polda'], true)
                ? $item->id
                : ($poldaSemua->first(fn (Satuan $induk) => str_starts_with((string) $item->path, (string) $induk->path))?->id ?? $item->id),
        ]);
        // Akun yang cakupannya hanya di bawah Polda (belum tahap ini) tetap melihat satuannya sendiri.
        if ($levelMabes && ($poldaSemua->isNotEmpty() || $satuan->contains('jenis', 'mabes'))) {
            $gulungAngka = fn ($angka) => $angka->groupBy(fn ($nilai, $id) => $keInduk[$id] ?? $id)->map(fn ($kelompok) => (int) $kelompok->sum());
            $postingan = $gulungAngka($postingan);
            $isu = $gulungAngka($isu);
            $tiketBuka = $gulungAngka($tiketBuka);
            $tiketLewat = $gulungAngka($tiketLewat);
            $tiketSelesai = $gulungAngka($tiketSelesai);
            $postinganPlatform = $postinganPlatform->groupBy(fn ($nilai, $id) => $keInduk[$id] ?? $id)->map(function ($kelompok) {
                $hasil = [];
                foreach ($kelompok as $platform) {
                    foreach ($platform as $kode => $jumlah) {
                        $hasil[$kode] = ($hasil[$kode] ?? 0) + $jumlah;
                    }
                }

                return collect($hasil);
            });
            $jumlahBukanNull = function ($kelompok, string $kunci): ?int {
                $nilai = $kelompok->pluck($kunci.'.total')->filter(fn ($n) => $n !== null);

                return $nilai->isEmpty() ? null : (int) $nilai->sum();
            };
            $metrikPerUnit = $metrikPerUnit->groupBy(fn ($nilai, $id) => $keInduk[$id] ?? $id)->map(fn ($kelompok) => [
                'suka' => ['total' => $jumlahBukanNull($kelompok, 'suka'), 'tercatat' => (int) $kelompok->sum('suka.tercatat')],
                'komentar' => ['total' => $jumlahBukanNull($kelompok, 'komentar'), 'tercatat' => (int) $kelompok->sum('komentar.tercatat')],
                'postingan' => (int) $kelompok->sum('postingan'),
            ]);
            $satuan = $satuan->whereIn('jenis', ['mabes', 'polda'])->values();
        }


        $penanda = $satuan->whereNotNull('lintang')->whereNotNull('bujur')->values()->map(fn (Satuan $item) => [
            'id' => $item->id,
            'nama' => $item->nama,
            'lintang' => $item->lintang,
            'bujur' => $item->bujur,
            'postingan' => (int) ($postingan[$item->id] ?? 0),
            'platform' => ($postinganPlatform[$item->id] ?? collect())->all(),
            'metrik' => $metrikPerUnit[$item->id] ?? ['suka' => ['total' => null, 'tercatat' => 0], 'komentar' => ['total' => null, 'tercatat' => 0], 'postingan' => 0],
            'isu' => (int) ($isu[$item->id] ?? 0),
            'tiketBuka' => (int) ($tiketBuka[$item->id] ?? 0),
            'tiketLewat' => (int) ($tiketLewat[$item->id] ?? 0),
            'tiketSelesai' => (int) ($tiketSelesai[$item->id] ?? 0),
            // Satuan yang semua angkanya 0 tidak digambar di peta; tetap ada di daftar atensi.
        ])->filter(fn (array $p) => $p['postingan'] + $p['isu'] + $p['tiketBuka'] + $p['tiketLewat'] + $p['tiketSelesai'] > 0)->values();

        // Peringkat atensi per tingkat. Setiap baris menjumlah satuan itu dan seluruh turunannya dalam cakupan,
        // sehingga Polda dan Polres tidak pernah bercampur dalam satu daftar.
        $jenisTingkat = ['polda' => ['polda']] + ($levelMabes ? [] : ['polres' => ['polres', 'polresta', 'polrestabes']]);
        $peringkatAtensi = collect($jenisTingkat)->map(fn (array $jenis) => $satuanMentah->whereIn('jenis', $jenis)->map(function (Satuan $induk) use ($satuanMentah, $angkaMentah) {
            $turunan = $satuanMentah->filter(fn (Satuan $item) => str_starts_with((string) $item->path, (string) $induk->path))->pluck('id');
            $jumlah = fn (string $kunci) => (int) $turunan->sum(fn ($id) => (int) ($angkaMentah[$kunci][$id] ?? 0));
            $baris = ['id' => $induk->id, 'nama' => $induk->nama, 'jenis' => ucfirst($induk->jenis), 'postingan' => $jumlah('postingan'), 'isu' => $jumlah('isu'), 'buka' => $jumlah('buka'), 'lewat' => $jumlah('lewat')];

            return $baris + ['skor' => $baris['isu'] * 2 + $baris['buka'] + $baris['lewat'] * 3];
        })->sortBy(fn (array $b) => [-$b['lewat'], -$b['isu'], -$b['buka'], $b['nama']])->values());
        $tingkatAvailable = $peringkatAtensi->filter(fn ($baris) => $baris->isNotEmpty())->keys();
        // Tingkat Polres hanya ditawarkan kepada pengguna Polda; Mabes melihat Polda saja (angka digulung).
        $tingkatAtensi = in_array($request->query('level'), $tingkatAvailable->all(), true) ? $request->query('level') : 'polda';
        $polda = $peringkatAtensi[$tingkatAtensi];

        $nama = fn (array $kamus, array $kode) => implode(', ', array_map(fn ($k) => $kamus[$k], $kode));
        $labelIsu = $filter['tingkat'] !== null ? 'Data '.$nama(self::TINGKAT_PETA, $filter['tingkat']) : 'Data';

        $ringkasFilter = collect([
            $filter['tingkat'] !== null ? 'Tingkat: '.$nama(self::TINGKAT_PETA, $filter['tingkat']).' ('.$labelIsu.')' : null,
            $filter['periode'] !== null ? 'Periode: '.Rentang::label($filter['periode']) : null,
            $filter['platform'] !== null ? 'Platform: '.$nama(self::PLATFORM_PETA, $filter['platform']) : null,
            $filter['sentimen'] !== null ? 'Sentimen: '.$nama(self::SENTIMEN_PETA, $filter['sentimen']) : null,
            $filter['polda'] !== null ? 'Polda: '.($opsiPolda->firstWhere('id', $filter['polda'])?->nama ?? '#'.$filter['polda']) : null,
            $filter['dari'] !== null || $filter['sampai'] !== null ? 'Tanggal: '.($filter['dari'] ?? '…').' s.d. '.($filter['sampai'] ?? '…') : null,
        ])->filter()->values();

        return view('peta', [
            'satuan' => $satuan,
            'penanda' => $penanda,
            // Akun Polda, atau Mabes yang menyaring satu Polda: peta dibuka di wilayah Polda itu.
            'bingkai' => Satuan::bingkaiPeta($poldaSemua->pluck('kode')),
            'postingan' => $postingan,
            'totalPostingan' => $totalPostingan,
            'tanpaWilayah' => $tanpaWilayah,
            'metrikPerUnit' => $metrikPerUnit,
            'metrikProvinsi' => $metrikProvinsi,
            'isu' => $isu,
            'tiketBuka' => $tiketBuka,
            'tiketLewat' => $tiketLewat,
            'peringkatAtensi' => $polda,
            'tingkatAtensi' => $tingkatAtensi,
            'labelTingkat' => ['polda' => 'Polda', 'polres' => 'Polres'],
            'levelMabes' => $levelMabes,
            'tingkatTersedia' => $tingkatAvailable,
            'maksSkorAtensi' => max(1, (int) $polda->max('skor')),
            'filter' => $filter,
            'filterAktif' => $filterAktif,
            'ringkasFilter' => $ringkasFilter,
            'labelIsu' => $labelIsu,
            'opsiTingkat' => self::TINGKAT_PETA,
            'opsiPeriode' => Rentang::opsi(),
            'opsiPlatform' => self::PLATFORM_PETA,
            'opsiSentimen' => self::SENTIMEN_PETA,
            'opsiPolda' => $opsiPolda,
        ]);
    }

    /** Rincian kartu Peta; agregat tetap geografis, baris mentah mengikuti cakupan data pengguna. */
    public function rincianPeta(Request $request, string $metrik)
    {
        $pengguna = $request->user();
        // Tautan hasil pencarian membuka satu satuan beserta turunannya bila itu Polda.
        if ($metrik === 'satuan' && $request->filled('satuan')) {
            $querySatuan = $this->cakupan->satuan($pengguna);
            $pilihan = (clone $querySatuan)->findOrFail($request->integer('satuan'));
            $querySatuan = $pilihan->jenis === 'polda'
                ? $querySatuan->denganTurunan($pilihan)
                : $querySatuan->whereKey($pilihan->id);
        } else {
            $querySatuan = $this->cakupan->satuan($pengguna);
        }
        $filter = $this->filterPeta($request);
        $satuan = $this->batasiPolda($querySatuan->orderBy('path')->get(['id', 'nama', 'jenis', 'path']), $filter['polda']);
        $ids = $satuan->pluck('id');
        $title = ['postingan' => 'Postingan berbeda', 'tiket' => 'Tiket terbuka', 'sla' => 'Terlambat penanganan', 'satuan' => 'Satuan dalam wilayah'][$metrik];
        $rows = collect();
        $satuanDipilih = $satuan->firstWhere('id', $request->integer('satuan'));
        abort_if($request->filled('satuan') && ! $satuanDipilih, 404);
        $idsRincian = $satuanDipilih
            ? ($satuanDipilih->jenis === 'polda'
                ? Satuan::query()->denganTurunan($satuanDipilih)->whereIn('id', $ids)->pluck('id')
                : collect([$satuanDipilih->id]))
            : $ids;
        $filterRincian = \App\Support\Pilihan::kueri($filter);
        if ($satuanDipilih) {
            $filterRincian['satuan'] = $satuanDipilih->id;
        }
        $total = 0;
        $aggregateTotal = 0;
        $catatan = null;
        $tanpaCakupanTiket = in_array($metrik, ['tiket', 'sla'], true) && ! $this->cakupan->bisaMelihatTiket($pengguna);

        if ($metrik === 'satuan') {
            // Tanpa satuan terpilih angkanya harus sama dengan Peta: hanya pengguna tingkat Mabes yang digulung ke Mabes/Polda.
            $rows = $satuan->whereIn('id', $idsRincian)->when(($satuanDipilih || $this->levelMabesPeta($pengguna)) && $satuan->contains(fn ($item) => in_array($item->jenis, ['mabes', 'polda'], true)), fn ($koleksi) => $koleksi->whereIn('jenis', ['mabes', 'polda']))->values();
            $total = $aggregateTotal = $rows->count();
        } elseif ($metrik === 'postingan') {
            $mention = $this->filterMentionPeta(DB::table('mention')
                ->join('isu', 'isu.id', '=', 'mention.isu_id')
                ->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
                ->whereIn('isu.satuan_wilayah_id', $idsRincian)
                ->when(! $this->cakupan->isuNasional($pengguna), fn ($q) => $q->whereIn('isu.id', $this->cakupan->isu($pengguna)->select('isu.id'))), $filter);
            $kontenIds = (clone $mention)->select('sumber_konten.id')->distinct();
            $rows = SumberKonten::query()->whereIn('id', $kontenIds)->orderByDesc('diambil_pada')->orderByDesc('id')->paginate(15)->appends($filterRincian);
            $total = (clone $mention)->distinct()->count('sumber_konten.id');
            $aggregateTotal = $total;
        } else {
            $dasar = $this->tiketPetaQuery($pengguna, $idsRincian, $filter, $metrik === 'sla');
            $rows = $dasar->with('satuanTujuan')->orderBy('sla_batas_at')->orderByDesc('id')->paginate(15)->appends($filterRincian);
            $total = $aggregateTotal = $rows->total();
            $catatan = 'Angka dan daftar hanya menghitung tiket yang dapat Anda akses di wilayah pada peta.';
        }

        return view('peta-rincian', compact('metrik', 'title', 'rows', 'total', 'aggregateTotal', 'filter', 'catatan', 'satuanDipilih', 'tanpaCakupanTiket'));
    }

    private function tiketPetaQuery(Pengguna $pengguna, $ids, array $filter, bool $lewat = false): Builder
    {
        $aktif = collect($filter)->contains(fn ($nilai) => $nilai !== null);

        return $this->cakupan->tiket($pengguna)->whereNotIn('status', StatusTiket::nilaiSelesai())
            ->whereIn('satuan_tujuan_id', $ids)
            ->when($aktif, fn (Builder $q) => $q->whereIn('isu_id', $this->filterIsuPeta(Isu::query(), $filter)->select('isu.id')))
            ->when($lewat, fn (Builder $q) => $q->where('sla_batas_at', '<', now()));
    }

    /**
     * Membaca filter Peta dari query string. Nilai di luar pilihan diabaikan (sama seperti Alarm).
     *
     * @return array{tingkat: ?list<string>, periode: ?string, platform: ?list<string>, sentimen: ?list<string>, polda: ?int, dari: ?string, sampai: ?string}
     */
    private function filterPeta(Request $request): array
    {
        $tingkat = $request->query('tingkat');
        $periode = $request->query('periode');
        $platform = $request->query('platform');
        $sentimen = $request->query('sentimen');
        $polda = $request->query('polda');
        $tanggal = function (string $kunci) use ($request): ?string {
            $nilai = $request->query($kunci);

            return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) && checkdate((int) substr($nilai, 5, 2), (int) substr($nilai, 8, 2), (int) substr($nilai, 0, 4)) ? $nilai : null;
        };

        return [
            'tingkat' => \App\Support\Pilihan::daftar($tingkat, array_keys(self::TINGKAT_PETA)) ?: null,
            'periode' => ($kodePeriode = Rentang::kode($periode)) !== Rentang::SEMUA ? $kodePeriode : null,
            'platform' => \App\Support\Pilihan::daftar($platform, array_keys(self::PLATFORM_PETA)) ?: null,
            'sentimen' => \App\Support\Pilihan::daftar($sentimen, array_keys(self::SENTIMEN_PETA)) ?: null,
            'polda' => is_string($polda) && ctype_digit($polda) && (int) $polda > 0 ? (int) $polda : null,
            // Rentang tanggal memakai hari kalender WIB, dan ikut berlaku bersama periode.
            'dari' => $tanggal('dari'),
            'sampai' => $tanggal('sampai'),
        ];
    }

    /**
     * Filter untuk query isu. Periode memakai isu.created_at.
     */
    private function filterIsuPeta(Builder $query, array $filter): Builder
    {
        return $query
            ->when($filter['tingkat'], fn (Builder $q, array $tingkat) => $q->whereIn('isu.level', $tingkat))
            ->when($filter['periode'], fn (Builder $q, string $kode) => Rentang::saring($q, 'isu.created_at', $kode))
            ->when($filter['dari'], fn (Builder $q, string $dari) => $q->where('isu.created_at', '>=', Carbon::parse($dari, 'Asia/Jakarta')->startOfDay()->utc()))
            ->when($filter['sampai'], fn (Builder $q, string $sampai) => $q->where('isu.created_at', '<=', Carbon::parse($sampai, 'Asia/Jakarta')->endOfDay()->utc()))
            ->when($filter['sentimen'], fn (Builder $q, array $sentimen) => $q->whereHas('mention.sumber', fn ($s) => $s->whereIn('sentimen', $sentimen)))
            ->when($filter['platform'], fn (Builder $q, array $platform) => $q->whereHas('mention.sumber', fn ($s) => $s->whereIn('platform', $platform)));
    }

    /**
     * Filter untuk query sebutan yang digabung dengan isu dan sumber konten. Periode memakai
     * sumber_konten.created_at (waktu masuk sistem), sama dengan Ringkasan.
     */
    private function filterMentionPeta(QueryBuilder $query, array $filter): QueryBuilder
    {
        return $query
            ->when($filter['tingkat'], fn (QueryBuilder $q, array $tingkat) => $q->whereIn('isu.level', $tingkat))
            ->when($filter['periode'], fn (QueryBuilder $q, string $kode) => Rentang::saring($q, 'sumber_konten.created_at', $kode))
            ->when($filter['dari'], fn (QueryBuilder $q, string $dari) => $q->where('sumber_konten.created_at', '>=', Carbon::parse($dari, 'Asia/Jakarta')->startOfDay()->utc()))
            ->when($filter['sampai'], fn (QueryBuilder $q, string $sampai) => $q->where('sumber_konten.created_at', '<=', Carbon::parse($sampai, 'Asia/Jakarta')->endOfDay()->utc()))
            ->when($filter['sentimen'], fn (QueryBuilder $q, array $sentimen) => $q->whereIn('sumber_konten.sentimen', $sentimen))
            ->when($filter['platform'], fn (QueryBuilder $q, array $platform) => $q->whereIn('sumber_konten.platform', $platform));
    }

    /** Pengguna tingkat Mabes melihat Peta digulung ke Polda; pengguna Polda melihat satuan di bawahnya apa adanya. */
    private function levelMabesPeta(Pengguna $pengguna): bool
    {
        return $pengguna->punyaPeran(PeranKode::SuperAdmin)
            || $pengguna->perananAktif()->contains(fn ($item) => $item->cakupan->jenis === 'mabes');
    }

    /** Batasi satuan peta ke satu Polda beserta turunannya. Polda di luar cakupan diabaikan. */
    private function batasiPolda($satuan, ?int $poldaId)
    {
        $polda = $poldaId ? $satuan->firstWhere('id', $poldaId) : null;

        return $polda ? $satuan->filter(fn (Satuan $item) => str_starts_with((string) $item->path, (string) $polda->path))->values() : $satuan;
    }
}
