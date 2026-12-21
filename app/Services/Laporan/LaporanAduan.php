<?php

namespace App\Services\Laporan;

use App\Enums\LevelIsu;
use App\Enums\Platform;
use App\Enums\StatusTiket;
use App\Models\Satuan;
use App\Models\SumberKonten;
use App\Models\Tiket;
use App\Support\Zona;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Laporan penanganan aduan media sosial per periode (harian, mingguan, bulanan, atau rentang), untuk Polda dan Mabes.
 * Satu baris per tiket dalam cakupan: akun dan tautan dari postingan sumber, uraian dari ringkasan tiket,
 * Polres dari penerima link, dan screenshot dari capture postingan sumber (atau thumbnail postingan bila capture tidak ada).
 */
class LaporanAduan
{
    /** Rentang custom paling panjang supaya PDF tetap ringan. */
    public const MAKS_HARI = 93;

    public const JENIS = ['hari' => 'Harian', 'minggu' => 'Mingguan', 'bulan' => 'Bulanan', 'rentang' => 'Rentang tanggal'];

    /** Kata sifat laporan di judul: LAPORAN HARIAN, LAPORAN MINGGUAN, dan seterusnya. */
    private const SIFAT = ['hari' => 'HARIAN', 'minggu' => 'MINGGUAN', 'bulan' => 'BULANAN', 'rentang' => 'PERIODE'];

    /** Kategori tingkat urgensi tiket aduan (kolom tiket.tingkat_urgensi), dari yang paling mendesak. */
    public static function kategori(): array
    {
        return collect([LevelIsu::Rendah, LevelIsu::Sedang, LevelIsu::Tinggi, LevelIsu::Kritis])->mapWithKeys(fn (LevelIsu $l) => [$l->value => $l->label()])->all();
    }

    /** Nama kategori terpilih untuk judul dan ringkasan, urut Rendah ke Kritis seperti di halaman lain: "Tinggi, Kritis". */
    public static function labelKategori(array $kategori): string
    {
        return implode(', ', array_intersect_key(self::kategori(), array_flip($kategori)));
    }

    /**
     * Periode dari isian form. Tanggal tidak sah memakai hari ini; rentang terbalik ditukar; rentang dibatasi MAKS_HARI.
     *
     * @return array{jenis: string, tanggal: string, dari: CarbonImmutable, sampai: CarbonImmutable, label: string, kategori: list<string>, judul: string, tiket: list<int>}
     */
    public function periode(array $isian): array
    {
        $zona = Zona::nama();
        $tanggal = $this->tanggal($isian['tanggal'] ?? null, $zona) ?? CarbonImmutable::now($zona)->startOfDay();
        $jenis = is_string($isian['jenis'] ?? null) && array_key_exists($isian['jenis'], self::JENIS) ? $isian['jenis'] : 'hari';

        [$dari, $sampai] = match ($jenis) {
            'minggu' => [$tanggal->startOfWeek(CarbonImmutable::MONDAY), $tanggal->endOfWeek(CarbonImmutable::SUNDAY)],
            'bulan' => [$tanggal->startOfMonth(), $tanggal->endOfMonth()],
            'rentang' => $this->rentang($isian, $zona, $tanggal),
            default => [$tanggal, $tanggal->endOfDay()],
        };

        $label = $jenis === 'hari'
            ? Str::upper($dari->translatedFormat('l j F Y'))
            : ($jenis === 'bulan' ? Str::upper($dari->translatedFormat('F Y')) : Str::upper($dari->translatedFormat('j F Y').' – '.$sampai->translatedFormat('j F Y')));

        // Kategori boleh lebih dari satu: larik dari form, atau teks berpemisah koma dari tautan.
        // Kosong, di luar daftar, atau semua tingkat terpilih berarti semua tingkat urgensi ([]).
        $mentah = $isian['kategori'] ?? [];
        $mentah = is_string($mentah) ? explode(',', $mentah) : (is_array($mentah) ? array_filter($mentah, 'is_string') : []);
        $kategori = array_values(array_intersect(array_keys(self::kategori()), $mentah));
        $kategori = count($kategori) === count(self::kategori()) ? [] : $kategori;
        $judul = 'LAPORAN '.self::SIFAT[$jenis].($kategori ? ' KATEGORI "'.Str::upper(self::labelKategori($kategori)).'"' : '');

        // Postingan pilihan (id tiket): larik dari form, atau teks berpemisah koma dari tautan. Kosong berarti semua.
        $tiket = $isian['tiket'] ?? [];
        $tiket = is_string($tiket) ? explode(',', $tiket) : (is_array($tiket) ? array_filter($tiket, 'is_scalar') : []);
        $tiket = array_values(array_unique(array_filter(array_map('intval', $tiket), fn (int $id) => $id > 0)));

        return ['jenis' => $jenis, 'tanggal' => $tanggal->toDateString(), 'dari' => $dari, 'sampai' => $sampai, 'label' => $label, 'kategori' => $kategori, 'judul' => $judul, 'tiket' => $tiket];
    }

    /**
     * Baris laporan: tiket yang dibuat dalam periode dengan satuan tujuan di dalam cakupan.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function baris(Satuan $cakupan, CarbonImmutable $dari, CarbonImmutable $sampai, array $kategori = [], array $tiket = []): Collection
    {
        // Pilihan postingan hanya mempersempit: id di luar cakupan atau periode tetap tidak ikut.
        return $this->kueri($cakupan, $dari, $sampai, $kategori)
            ->when($tiket, fn ($q) => $q->whereKey($tiket))
            ->with(['satuanTujuan:id,nama', 'isu.sumber', 'isu.sumberLevel', 'isu.kataKunci', 'disposisi.satuan:id,nama'])
            ->get()
            ->map(fn (Tiket $tiket) => $this->susun($tiket))
            ->pipe(fn (Collection $baris) => $this->lengkapiGambarPostingan($baris));
    }

    /**
     * Daftar ringkas untuk memilih postingan di form: nomor, akun, platform, uraian, dan urgensi.
     *
     * @return Collection<int, array{id: int, nomor: string, akun: ?string, platform: ?string, uraian: ?string, urgensi: string, teks: ?string, tautan: ?string, polda: ?string}>
     */
    public function pilihan(Satuan $cakupan, CarbonImmutable $dari, CarbonImmutable $sampai, array $kategori = []): Collection
    {
        // Yang sudah selesai (tertangani, ditolak, duplikat) tidak perlu dipilih lagi; tanpa pilihan, laporan tetap memuat semuanya.
        return $this->kueri($cakupan, $dari, $sampai, $kategori)->whereNotIn('status', StatusTiket::nilaiSelesai())
            ->with(['isu.sumber', 'satuanTujuan:id,nama'])->get()->map(function (Tiket $tiket) {
            $post = ($tiket->isu?->sumber ?? collect())->sortByDesc('engagement')->first();

            return [
                'id' => $tiket->id, 'nomor' => $tiket->nomor,
                'akun' => $post?->akun ? '@'.ltrim($post->akun, '@') : null,
                'platform' => $post ? Platform::label($post->platform) : null,
                'uraian' => $tiket->ringkasan, 'urgensi' => strtolower((string) $tiket->tingkat_urgensi),
                // Isi postingan dan tautannya, supaya pemilih tahu apa yang dicentang tanpa membuka tiket.
                'teks' => $post?->teks, 'tautan' => $post?->tautanPublik(), 'polda' => $tiket->satuanTujuan?->nama,
            ];
        });
    }

    private function kueri(Satuan $cakupan, CarbonImmutable $dari, CarbonImmutable $sampai, array $kategori)
    {
        return Tiket::query()
            ->whereIn('satuan_tujuan_id', Satuan::query()->denganTurunan($cakupan)->select('id'))
            ->whereBetween('created_at', [$dari->utc(), $sampai->utc()])
            ->when($kategori, fn ($q) => $q->whereIn('tingkat_urgensi', $kategori))
            ->orderBy('created_at')->orderBy('id');
    }

    /**
     * Baris tanpa capture memakai gambar postingan sumber (sampul video/foto dari hasil
     * pengambilan), diunduh bersamaan supaya laporan sebulan tetap cepat.
     *
     * @param  Collection<int, array<string, mixed>>  $baris
     * @return Collection<int, array<string, mixed>>
     */
    private function lengkapiGambarPostingan(Collection $baris): Collection
    {
        $perlu = $baris->filter(fn (array $b) => ! $b['screenshot'] && self::gambarAman($b['gambar_url']))->map(fn (array $b) => $b['gambar_url']);
        foreach ($perlu->chunk(10, true) as $kelompok) {
            try {
                $respons = Http::pool(fn (Pool $pool) => $kelompok->map(fn (string $url, int $i) => $pool->as((string) $i)
                    ->timeout(8)->connectTimeout(4)->get($url))->all());
            } catch (Throwable) {
                continue;
            }
            foreach ($kelompok as $i => $url) {
                $r = $respons[(string) $i] ?? null;
                if ($r instanceof Response && $r->successful() && strlen($r->body()) <= 8_000_000) {
                    $baris[$i] = ['screenshot' => $this->perkecil($r->body())] + $baris[$i];
                }
            }
        }

        return $baris->map(fn (array $b) => collect($b)->except('gambar_url')->all());
    }

    /** shortcut: hanya https dengan nama host (bukan IP/localhost); cukup untuk URL CDN platform dari hasil pengambilan. */
    public static function gambarAman(?string $url): bool
    {
        $host = is_string($url) ? (string) parse_url($url, PHP_URL_HOST) : '';

        return $host !== '' && parse_url((string) $url, PHP_URL_SCHEME) === 'https'
            && ! filter_var($host, FILTER_VALIDATE_IP) && ! in_array(strtolower($host), ['localhost'], true) && str_contains($host, '.');
    }

    /** Emoji dan simbol piktograf tidak ada di font PDF (tampil sebagai kotak). */
    private static function tanpaEmoji(?string $teks): ?string
    {
        return $teks === null ? null : trim(preg_replace('/ {2,}/', ' ', (string) preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE00}-\x{FE0F}\x{200D}\x{20E3}\x{E000}-\x{F8FF}]/u', '', $teks)));
    }

    /** @return array<string, mixed> */
    private function susun(Tiket $tiket): array
    {
        /** @var SumberKonten|null $post */
        $post = ($tiket->isu?->sumber ?? collect())->sortByDesc('engagement')->first();
        // Penerima link selain Polda tujuan itu sendiri (Polda sudah tampil di baris terakhir).
        $polres = $tiket->disposisi->map(fn ($d) => $d->satuan?->nama ?? $d->penerima())->filter()->unique()
            ->reject(fn (string $nama) => $nama === $tiket->satuanTujuan?->nama)->values();

        return [
            'nomor' => $tiket->nomor,
            'akun' => $post?->akun ? '@'.ltrim($post->akun, '@') : null,
            'tautan_akun' => $post ? $this->profil($post) : null,
            'tanggal' => $post?->diambil_pada?->copy()->timezone(Zona::nama())->format('d/m/Y')
                ?? $tiket->created_at->copy()->timezone(Zona::nama())->format('d/m/Y'),
            'judul' => $post ? self::tanpaEmoji('Postingan akun media sosial '.Platform::label($post->platform).($post->akun ? ' @'.ltrim($post->akun, '@') : '')) : null,
            'platform' => $post ? Str::upper('Media sosial '.Platform::label($post->platform)) : null,
            'uraian' => self::tanpaEmoji($tiket->ringkasan),
            'topik' => $tiket->isu?->topik(),
            'polres' => $polres->all(),
            'polda' => $tiket->satuanTujuan?->nama,
            'urgensi' => strtolower((string) $tiket->tingkat_urgensi),
            'status' => $tiket->status->value,
            'langkah' => self::langkahRekomendasi($tiket->ringkasan, $tiket->isu?->topik(), $tiket->status, self::isianLangkah($tiket->ringkasan, $post)),
            'respon_awal' => $tiket->status->selesai() ? null : self::responAwal($tiket->ringkasan, $tiket->isu?->topik(), $tiket->satuanTujuan?->nama, $post),
            'terlambat' => $this->terlambat($tiket),
            'screenshot' => $this->gambarBerkas($tiket->capture_path),
            'tautan_berita' => $post?->tautanPublik(),
            'gambar_url' => $post?->gambar_url ?? ($tiket->isu?->sumber ?? collect())->whereNotNull('gambar_url')->sortByDesc('impresi')->first()?->gambar_url,
        ];
    }

    /** Lewat batas waktu penanganan: ditutup setelah batas, atau masih terbuka padahal batasnya sudah lewat. */
    private function terlambat(Tiket $tiket): bool
    {
        return $tiket->lewatBatas();
    }

    /**
     * Ringkasan eksekutif untuk pimpinan: hitungan per Polda dan rekomendasi yang disusun dengan aturan dari data
     * (tanpa Autonomus, tanpa angka di luar baris laporan). Belum ditindaklanjuti = status Baru atau Terkirim; proses = sedang
     * ditangani atau divalidasi; Ditolak, Duplikat, dan Butuh informasi tidak masuk ketiganya.
     *
     * @param  Collection<int, array<string, mixed>>  $baris
     * @return array{total: int, kritis: int, belum: int, kritis_belum: int, proses: int, terlambat: int, selesai: int, per_polda: list<array<string, mixed>>, rekomendasi: list<string>}
     */
    public function ringkasan(Collection $baris): array
    {
        $hitung = function (Collection $b): array {
            $status = fn (array $x) => StatusTiket::from($x['status']);

            return [
                'total' => $b->count(),
                'kritis' => $b->where('urgensi', 'kritis')->count(),
                'belum' => $b->filter(fn ($x) => in_array($status($x), [StatusTiket::Baru, StatusTiket::Terkirim], true))->count(),
                'kritis_belum' => $b->filter(fn ($x) => $x['urgensi'] === 'kritis' && in_array($status($x), [StatusTiket::Baru, StatusTiket::Terkirim], true))->count(),
                'proses' => $b->filter(fn ($x) => in_array($status($x), [StatusTiket::DalamPenanganan, StatusTiket::KonfirmasiLapangan, StatusTiket::MenungguValidasi, StatusTiket::Dikembalikan], true))->count(),
                'selesai' => $b->filter(fn ($x) => $status($x) === StatusTiket::Tertangani)->count(),
                'terlambat' => $b->where('terlambat', true)->count(),
            ];
        };

        $perPolda = $baris->groupBy(fn (array $b) => $b['polda'] ?? 'Tanpa satuan tujuan')
            ->map(fn (Collection $b, string $nama) => ['nama' => $nama] + $hitung($b))
            ->sortBy([['total', 'desc'], ['terlambat', 'desc'], ['nama', 'asc']])
            ->map(fn (array $p) => $p + ['rekomendasi' => self::rekomendasiPolda($p)])
            ->values()->all();

        $semua = $hitung($baris);

        return $semua + ['per_polda' => $perPolda, 'rekomendasi' => self::rekomendasiPimpinan($semua, $perPolda)];
    }

    /**
     * Kolom Langkah Rekomendasi di laporan harian (config/langkah_rekomendasi.php, tanpa Autonomus): langkah jenis kasus yang
     * pertama cocok dengan uraian, lalu langkah kategori data, lalu langkah umum. Tiket yang sudah selesai tidak diberi langkah.
     * Isian {inti}, {di_lokasi}, dan {kanal} diganti dari aduan itu sendiri, supaya aduan sejenis tetap terbaca berbeda.
     *
     * @param  array<string, string>  $isian
     * @return list<string>
     */
    private static function langkahRekomendasi(?string $uraian, ?string $topik, StatusTiket $status, array $isian = []): array
    {
        if ($status->selesai()) {
            return [];
        }
        $kasus = self::jenisKasus($uraian);
        $langkah = $kasus ? config("langkah_rekomendasi.kasus.$kasus.langkah")
            : (config("langkah_rekomendasi.topik.$topik") ?? config('langkah_rekomendasi.umum', []));

        return array_values(array_map(fn (string $l) => (string) self::tanpaEmoji(strtr($l, $isian)), $langkah));
    }

    /**
     * Isian templat langkah dari aduan: inti uraian dalam tanda kutip, tempat yang disebut konten, dan kanal tanggapan
     * yang sesuai asal unggahan (akun resmi di platform medsos, atau rilis kepada media untuk berita online).
     *
     * @return array<string, string>
     */
    private static function isianLangkah(?string $uraian, ?SumberKonten $post): array
    {
        $inti = rtrim(trim((string) self::tanpaEmoji($uraian)), " .,;:!?");
        $lokasi = trim((string) self::tanpaEmoji($post?->lokasi_ai));
        $kanal = match (true) {
            ! $post => 'kanal resmi Polri',
            $post->platform === Platform::MediaOnline->value => 'rilis resmi kepada media',
            default => 'akun resmi Polri di '.Platform::label($post->platform),
        };

        return [
            '{inti}' => $inti === '' ? 'isu tersebut' : '"'.Str::limit($inti, 90, '…').'"',
            '{di_lokasi}' => $lokasi === '' ? '' : ' di '.Str::limit($lokasi, 60, ''),
            '{kanal}' => $kanal,
        ];
    }

    /** Kode jenis kasus pertama di config/langkah_rekomendasi.php yang polanya cocok dengan uraian. */
    private static function jenisKasus(?string $uraian): ?string
    {
        $teks = Str::lower((string) $uraian);
        foreach (config('langkah_rekomendasi.kasus', []) as $kode => $kasus) {
            if (preg_match($kasus['pola'], $teks) === 1) {
                return $kode;
            }
        }

        return null;
    }

    /** Respon awal Polda tujuan di unggahan sumber, dipilih dengan urutan yang sama dengan langkah rekomendasi. */
    private static function responAwal(?string $uraian, ?string $topik, ?string $polda, ?SumberKonten $post): string
    {
        $kunci = self::jenisKasus($uraian) ?? $topik;
        $templat = ($kunci ? config("langkah_rekomendasi.respon.$kunci") : null) ?? config('langkah_rekomendasi.respon.umum');
        $unggahan = ! $post ? 'unggahan tersebut'
            : 'unggahan '.($post->akun ? '@'.ltrim($post->akun, '@').' ' : '').'di '.Platform::label($post->platform);

        return self::tanpaEmoji(strtr($templat, ['{polda}' => $polda ?: 'Polri', '{unggahan}' => $unggahan]));
    }

    /** @param  array<string, mixed>  $p */
    private static function rekomendasiPolda(array $p): string
    {
        $saran = [];
        if ($p['terlambat'] > 0) {
            $saran[] = "Selesaikan {$p['terlambat']} aduan yang melewati batas waktu penanganan.";
        }
        if ($p['kritis_belum'] > 0) {
            $saran[] = "Segera tindaklanjuti {$p['kritis_belum']} aduan kritis yang belum ditindaklanjuti.";
        } elseif ($p['belum'] > 0) {
            $saran[] = "Beri respons pada {$p['belum']} aduan yang belum ditindaklanjuti.";
        }
        if (! $saran && $p['proses'] > 0) {
            $saran[] = "Pantau {$p['proses']} aduan yang sedang ditangani sampai tertangani.";
        }

        return $saran ? implode(' ', $saran) : 'Pertahankan: tidak ada aduan yang tertunda.';
    }

    /**
     * @param  array<string, mixed>  $semua
     * @param  list<array<string, mixed>>  $perPolda
     * @return list<string>
     */
    private static function rekomendasiPimpinan(array $semua, array $perPolda): array
    {
        if ($semua['total'] === 0) {
            return [];
        }
        // Tiga Polda teratas menurut satu ukuran, hanya yang nilainya lebih dari nol, ditulis "Polda A (n), Polda B (m)".
        $teratas = fn (string $kunci) => collect($perPolda)->where($kunci, '>', 0)->sortByDesc($kunci)->take(3)
            ->map(fn ($p) => "{$p['nama']} ({$p[$kunci]})")->implode(', ');

        $saran = [];
        if ($semua['terlambat'] > 0) {
            $saran[] = "Minta penyelesaian {$semua['terlambat']} aduan yang melewati batas waktu penanganan, terutama di ".$teratas('terlambat').'.';
        }
        if ($semua['kritis_belum'] > 0) {
            $saran[] = "Prioritaskan {$semua['kritis_belum']} aduan kritis yang belum ditindaklanjuti: ".$teratas('kritis_belum').'.';
        }
        if ($semua['belum'] > 0) {
            $saran[] = "Dorong respons {$semua['belum']} aduan yang belum ditindaklanjuti, terbanyak di ".$teratas('belum').'.';
        }
        if (count($perPolda) > 1) {
            $atas = $perPolda[0];
            $saran[] = "Beban aduan terbanyak ada di {$atas['nama']}: {$atas['total']} dari {$semua['total']} aduan. Pantau kemampuan penanganannya.";
        }

        return $saran ?: ["Tidak ada aduan yang terlambat atau belum ditindaklanjuti dari {$semua['total']} aduan. Pertahankan kecepatan respons."];
    }

    /** Tautan profil akun seperti di template laporan (kolom Nama akun); platform tanpa pola profil memakai tautan postingan. */
    private function profil(SumberKonten $post): ?string
    {
        $akun = ltrim((string) $post->akun, '@');
        $pola = [
            'tiktok' => 'https://www.tiktok.com/@%s', 'instagram' => 'https://www.instagram.com/%s', 'x' => 'https://x.com/%s',
            'youtube' => 'https://www.youtube.com/@%s', 'threads' => 'https://www.threads.net/@%s', 'facebook' => 'https://www.facebook.com/%s',
        ][$post->platform] ?? null;

        return $pola && preg_match('/^[\w.]+$/u', $akun) ? sprintf($pola, $akun) : $post->tautanPublik();
    }

    /** Berkas gambar di penyimpanan sebagai data URI JPEG kecil; null bila hilang atau bukan gambar yang bisa dibaca. */
    public function gambarBerkas(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        try {
            $isi = Storage::disk(config('filesystems.default'))->get($path);
        } catch (Throwable) {
            return null;
        }

        return $isi ? $this->perkecil($isi) : null;
    }

    /** Foto diperkecil ke lebar 480 px JPEG supaya PDF ringan; tanpa GD foto asli dipakai. */
    private function perkecil(string $isi): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return 'data:image/jpeg;base64,'.base64_encode($isi);
        }
        // Bukan gambar yang bisa dibaca (mis. WebP tanpa dukungan, HTML galat): lewati daripada merusak PDF.
        if (! ($gambar = @imagecreatefromstring($isi))) {
            return null;
        }
        $lebar = imagesx($gambar);
        if ($lebar > 480) {
            $kecil = imagescale($gambar, 480);
            imagedestroy($gambar);
            $gambar = $kecil;
        }
        ob_start();
        imagejpeg($gambar, null, 75);
        imagedestroy($gambar);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    private function tanggal(mixed $nilai, string $zona): ?CarbonImmutable
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }
        $hasil = CarbonImmutable::createFromFormat('!Y-m-d', $nilai, $zona);

        return $hasil && $hasil->format('Y-m-d') === $nilai ? $hasil : null;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function rentang(array $isian, string $zona, CarbonImmutable $cadangan): array
    {
        $dari = $this->tanggal($isian['dari'] ?? null, $zona) ?? $cadangan;
        $sampai = $this->tanggal($isian['sampai'] ?? null, $zona) ?? $dari;
        if ($sampai->lt($dari)) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        if ($dari->diffInDays($sampai) >= self::MAKS_HARI) {
            $sampai = $dari->addDays(self::MAKS_HARI - 1);
        }

        return [$dari, $sampai->endOfDay()];
    }
}
