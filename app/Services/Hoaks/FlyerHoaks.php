<?php

namespace App\Services\Hoaks;

use App\Enums\Hak;
use App\Models\KlarifikasiHoaks;
use App\Models\Pengguna;
use App\Models\Tiket;
use App\Services\Wilayah\CakupanTiket;
use App\Models\KlarifikasiPublikasi;
use App\Models\SumberKonten;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * E-flyer klarifikasi hoaks (poster potret 1080x1350, PNG dan HTML cetak dari data yang sama). Dipakai bersama oleh rute web /hoaks/{id}/flyer.png
 * dan API /api/hoaks/{id}/flyer.png, sehingga otorisasi dan tampilan selalu sama.
 */
class FlyerHoaks
{
    public function __construct(private readonly CakupanTiket $cakupan) {}

    /**
     * Tiket hoaks yang dapat diklarifikasi. Tanpa hak dijawab 403, di luar cakupan atau
     * bukan hasil hoaks dijawab 404.
     */
    public function tiketHoax(Pengguna $pengguna, int $id): Tiket
    {
        abort_unless($pengguna->punyaHak(Hak::HoaksKlarifikasi), 403, 'Anda tidak berwenang mengelola klarifikasi hoaks.');

        return $this->cakupan->tiket($pengguna)
            ->whereKey($id)
            ->whereHas('hasilCekTerakhir', fn ($q) => $q->where('hasil', 'hoax'))
            ->with('satuanTujuan:id,nama')
            ->firstOrFail();
    }

    private const LEBAR = 1080;

    private const TINGGI = 1350;

    private const MARGIN = 72;

    private const PLATFORM = [
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X', 'twitter' => 'X', 'tiktok' => 'TikTok',
        'youtube' => 'YouTube', 'threads' => 'Threads', 'berita' => 'Media berita',
    ];

    /** Teks tetap e-flyer yang bisa diganti per klarifikasi (kolom teks_flyer); satuan dan beredar punya bawaan dinamis. */
    public const TEKS = [
        'instansi' => 'Kepolisian Negara Republik Indonesia',
        'sub' => 'Klarifikasi resmi · SAS',
        'stempel' => 'HOAKS',
        'label_beredar' => 'Beredar di',
        'label_tanggal' => 'Tanggal',
        'label_klaim' => 'Klaim yang beredar',
        'label_fakta' => 'Faktanya',
        'label_kaki' => 'Klarifikasi resmi',
    ];

    private const AJAKAN = 'Cek fakta · laporkan hoaks · sebarkan kebenaran';

    /** @var array<int, ?\GdImage> */
    private array $gambarTiket = [];

    /** Ringkasan tiket sering diawali "Facebook: ..."; nama platform sudah tampil terpisah. */
    public function klaimOtomatis(Tiket $tiket): string
    {
        return preg_replace('/^(facebook|instagram|x|twitter|tiktok|youtube|threads)\s*:\s*/i', '', (string) ($tiket->isu?->ringkasan ?: $tiket->ringkasan));
    }

    /** Platform asal postingan (maks. dua, paling banyak), kosong bila tidak diketahui. */
    public function platformOtomatis(Tiket $tiket): string
    {
        return $tiket->isu_id
            ? SumberKonten::query()->whereHas('isu', fn ($q) => $q->whereKey($tiket->isu_id))
                ->selectRaw('platform, count(*) as n')->groupBy('platform')->orderByDesc('n')->limit(2)->pluck('platform')
                ->map(fn ($p) => self::PLATFORM[strtolower($p)] ?? ucfirst($p))->unique()->implode(' · ')
            : '';
    }

    /** Cuplikan persegi 440x440 (potong tengah): capture tiket dulu, lalu gambar postingan dengan tayangan terbanyak. */
    public function gambar(Tiket $tiket): ?\GdImage
    {
        if (array_key_exists($tiket->id, $this->gambarTiket)) {
            return $this->gambarTiket[$tiket->id];
        }

        $bita = null;
        if ($tiket->capture_path) {
            $disk = Storage::disk(config('filesystems.default'));
            $bita = $disk->exists($tiket->capture_path) ? $disk->get($tiket->capture_path) : null;
        }
        if ($bita === null && $tiket->isu_id) {
            $url = SumberKonten::query()->join('mention', 'mention.sumber_konten_id', '=', 'sumber_konten.id')
                ->where('mention.isu_id', $tiket->isu_id)->whereNotNull('sumber_konten.gambar_url')
                ->orderByDesc('sumber_konten.impresi')->value('sumber_konten.gambar_url');
            if (is_string($url) && str_starts_with($url, 'https://')) {
                // Gagal disimpan sebagai '' supaya tautan CDN yang mati tidak diambil ulang di tiap permintaan.
                $bita = Cache::remember('flyer-gambar:'.sha1($url), now()->addDay(), function () use ($url): string {
                    try {
                        $r = Http::timeout(6)->get($url);

                        return $r->successful() && strlen($r->body()) <= 5 * 1024 * 1024 ? $r->body() : '';
                    } catch (\Throwable) {
                        return '';
                    }
                });
            }
        }

        return $this->gambarTiket[$tiket->id] = $this->kotak((string) $bita);
    }

    private function kotak(string $bita): ?\GdImage
    {
        $info = $bita !== '' ? @getimagesizefromstring($bita) : false;
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return null;
        }
        $src = @imagecreatefromstring($bita);
        if (! $src) {
            return null;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $sisi = min($w, $h);
        $hasil = imagecreatetruecolor(440, 440);
        imagecopyresampled($hasil, $src, 0, 0, intdiv($w - $sisi, 2), intdiv($h - $sisi, 2), 440, 440, $sisi, $sisi);

        return $hasil;
    }

    /**
     * Bahan editor e-flyer (halaman tiket dan /hoaks/{id}); null bila pengguna tidak boleh mengklarifikasi tiket ini.
     *
     * @return ?array{klarifikasi: KlarifikasiHoaks, publikasi: \Illuminate\Support\Collection, klaimOtomatis: string, adaGambar: bool, platformOtomatis: string}
     */
    public function editor(Pengguna $pengguna, Tiket $tiket): ?array
    {
        if (! $pengguna->punyaHak(Hak::HoaksKlarifikasi) || $tiket->hasilCekTerakhir()->value('hasil') !== 'hoax'
            || ! $this->cakupan->tiket($pengguna)->whereKey($tiket->id)->exists()) {
            return null;
        }
        $klarifikasi = KlarifikasiHoaks::firstWhere('tiket_id', $tiket->id) ?? $this->drafBaru($tiket);

        return [
            'klarifikasi' => $klarifikasi,
            'publikasi' => $klarifikasi->exists ? $klarifikasi->publikasi()->get()->keyBy('kanal') : collect(),
            'klaimOtomatis' => $this->klaimOtomatis($tiket),
            'adaGambar' => $this->gambar($tiket) !== null,
            'platformOtomatis' => $this->platformOtomatis($tiket),
        ];
    }

    public function drafBaru(Tiket $tiket): KlarifikasiHoaks
    {
        return new KlarifikasiHoaks(['judul' => $tiket->ringkasan, 'fakta' => '', 'tampil_gambar' => true]);
    }

    /** PNG dari klarifikasi tersimpan, atau dari $klarifikasi yang belum disimpan (pratinjau langsung). */
    public function respons(Tiket $tiket, ?KlarifikasiHoaks $klarifikasi = null): Response
    {
        $klarifikasi ??= KlarifikasiHoaks::where('tiket_id', $tiket->id)->firstOrFail();

        return response($this->png($this->data($tiket, $klarifikasi)), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="klarifikasi-'.$tiket->nomor.'.png"',
        ]);
    }

    /**
     * Isi poster, dipakai PNG dan halaman HTML: baris teks sudah dibungkus dan dipotong
     * dengan metrik huruf yang sama, jadi kedua keluaran memuat teks yang persis sama.
     *
     * @return array{satuan: string, instansi: string, sub: string, stempel: string, stempelUkuran: int, labelBeredar: string, labelTanggal: string, labelKlaim: string, labelFakta: string, labelKaki: string, klaim: list<string>, judul: list<string>, fakta: list<string>, faktaUkuran: int, faktaBaris: int, platform: ?string, tanggal: string, url: string, qr: list<list<bool>>}
     */
    public function data(Tiket $tiket, KlarifikasiHoaks $klarifikasi): array
    {
        $font = resource_path('fonts/inter-variable.ttf');
        $lebarPanel = self::LEBAR - 2 * self::MARGIN - 80;

        // Teks ganti dari Humas (kosong = bawaan).
        $teks = fn (string $kunci, string $bawaan): string => trim((string) ($klarifikasi->teks_flyer[$kunci] ?? '')) ?: $bawaan;
        $platform = $teks('beredar', $this->platformOtomatis($tiket));
        $stempel = mb_strtoupper($teks('stempel', self::TEKS['stempel']));
        $stempelUkuran = 88;
        while ($stempelUkuran > 40 && self::lebar($font, $stempelUkuran, $stempel) > 420) {
            $stempelUkuran -= 2;
        }
        $lebarKepala = self::LEBAR - 2 * self::MARGIN - 152;

        $klaim = $klarifikasi->klaim ?: $this->klaimOtomatis($tiket);
        $tayang = KlarifikasiPublikasi::where('klarifikasi_id', $klarifikasi->id)->whereNotNull('tayang_pada')->min('tayang_pada');
        $tanggal = \Illuminate\Support\Carbon::parse($tayang ?? $klarifikasi->updated_at ?? now());
        $url = route('hoaks.resmi', $tiket->id);

        $judul = self::bungkus($font, 46, $klarifikasi->judul, $lebarPanel, 2);
        $panelTetap = 40 + 36 + count($judul) * 58 + 12 + 28;

        // Zona tengah 690 px (460..1150): coba dengan cuplikan besar dulu, lalu tanpa; fakta mengecil dulu sebelum dipotong.
        $gbr = $klarifikasi->tampil_gambar !== false ? $this->gambar($tiket) : null;
        // Urutan percobaan [sisi cuplikan, maks baris klaim]: fakta lebih penting, jadi klaim dipendekkan sebelum fakta dipotong.
        foreach ($gbr ? [[300, 5], [260, 5], [220, 5], [0, 3], [0, 2]] : [[0, 3], [0, 2]] as [$sisi, $maksKlaim]) {
            $lebarKlaim = self::LEBAR - 2 * self::MARGIN - 28 - ($sisi ? $sisi + 40 : 0);
            $klaimBaris = self::bungkus($font, 34, $klaim, $lebarKlaim, $maksKlaim);
            $tinggiKlaim = max(40 + count($klaimBaris) * 48, $sisi ? $sisi + 16 : 0);
            $ruangFakta = 690 - 36 - $tinggiKlaim - $panelTetap;
            foreach ([[38, 54], [34, 48], [30, 42]] as [$uk, $tb]) {
                $faktaBaris = self::bungkus($font, $uk, $klarifikasi->fakta, $lebarPanel, PHP_INT_MAX);
                if (count($faktaBaris) * $tb <= $ruangFakta) {
                    break 2;
                }
            }
        }
        if (count($faktaBaris) * $tb > $ruangFakta) {
            $faktaBaris = self::bungkus($font, 30, $klarifikasi->fakta, $lebarPanel, max(1, intdiv($ruangFakta, 42)));
        }
        if ($sisi === 0) {
            $gbr = null;
        }
        $uri = null;
        if ($gbr) {
            ob_start();
            imagejpeg($gbr, null, 85);
            $uri = 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
        }

        return [
            'satuan' => self::potong($font, 44, $teks('satuan', $tiket->satuanTujuan->nama), $lebarKepala),
            'instansi' => self::potong($font, 22, mb_strtoupper($teks('instansi', self::TEKS['instansi'])), $lebarKepala),
            'sub' => self::potong($font, 24, $teks('sub', self::TEKS['sub']), $lebarKepala),
            'stempel' => $stempel,
            'stempelUkuran' => $stempelUkuran,
            'labelBeredar' => self::potong($font, 22, mb_strtoupper($teks('label_beredar', self::TEKS['label_beredar'])), 600),
            'labelTanggal' => self::potong($font, 22, mb_strtoupper($teks('label_tanggal', self::TEKS['label_tanggal'])), 600),
            'labelKlaim' => self::potong($font, 22, mb_strtoupper($teks('label_klaim', self::TEKS['label_klaim'])), 600),
            'labelFakta' => self::potong($font, 22, mb_strtoupper($teks('label_fakta', self::TEKS['label_fakta'])), 600),
            'labelKaki' => self::potong($font, 22, $teks('label_kaki', self::TEKS['label_kaki']), 600),
            'klaim' => $klaimBaris,
            'judul' => $judul,
            'fakta' => $faktaBaris,
            'faktaUkuran' => $uk,
            'faktaBaris' => $tb,
            'ajakan' => $klarifikasi->ajakan ?: self::AJAKAN,
            'gambar' => $gbr,
            'gambarUri' => $uri,
            'gambarSisi' => $sisi,
            'platform' => $platform !== '' ? self::potong($font, 30, $platform, 380) : null,
            'tanggal' => $tanggal->timezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('d F Y'),
            'url' => $url,
            'urlTampil' => preg_replace('#^https?://#', '', $url),
            'qr' => $this->matriksQr($url),
        ];
    }

    /** @return list<list<bool>> */
    private function matriksQr(string $url): array
    {
        $m = Encoder::encode($url, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $baris = [];
        for ($y = 0; $y < $m->getHeight(); $y++) {
            for ($x = 0; $x < $m->getWidth(); $x++) {
                $baris[$y][$x] = $m->get($x, $y) === 1;
            }
        }

        return $baris;
    }

    /** @param array<string, mixed> $d */
    private function png(array $d): string
    {
        $k = imagecreatetruecolor(self::LEBAR, self::TINGGI);
        imagealphablending($k, true);
        $font = resource_path('fonts/inter-variable.ttf');
        $w = self::LEBAR;
        $m = self::MARGIN;

        // Latar: gradasi navy-950 ke navy-800 (token SENLERT), garis emas di atas.
        for ($y = 0; $y < self::TINGGI; $y++) {
            $t = $y / (self::TINGGI - 1);
            imageline($k, 0, $y, $w, $y, imagecolorallocate($k, (int) (6 + 9 * $t), (int) (16 + 26 * $t), (int) (36 + 56 * $t)));
        }
        $putih = imagecolorallocate($k, 255, 255, 255);
        $redup = imagecolorallocate($k, 190, 202, 222);
        $emas = imagecolorallocate($k, 230, 200, 121);
        $merah = imagecolorallocate($k, 224, 72, 72);
        $panel = imagecolorallocate($k, 18, 41, 90);
        $navy = imagecolorallocate($k, 8, 22, 50);
        imagefilledrectangle($k, 0, 0, $w, 12, imagecolorallocate($k, 201, 154, 62));

        // Kepala: lambang Polri di lingkaran putih, nama satuan.
        imagefilledellipse($k, $m + 62, 118, 124, 124, $putih);
        $logo = imagecreatefrompng(public_path('assets/img/logo-polri.png'));
        imagecopyresampled($k, $logo, $m + 20, 80, 0, 0, 84, 77, imagesx($logo), imagesy($logo));
        $x = $m + 152;
        self::tulis($k, 22, $x, 90, $emas, $font, $d['instansi']);
        self::tulis($k, 44, $x, 148, $putih, $font, $d['satuan'], true);
        self::tulis($k, 24, $x, 184, $redup, $font, $d['sub']);
        imagefilledrectangle($k, $m, 218, $w - $m, 220, $emas);

        // Stempel HOAKS, miring 5 derajat berlawanan arah jarum jam.
        $teks = $d['stempel'];
        $uk = $d['stempelUkuran'];
        $bb = imagettfbbox($uk, 0, $font, $teks);
        $tw = $bb[2] - $bb[0] + 4;
        $th = $bb[1] - $bb[7];
        [$bw, $bh] = [$tw + 64, $th + 52];
        [$cx, $cy] = [$m + 24 + $bw / 2, 340];
        $a = deg2rad(5);
        $putar = fn (float $px, float $py): array => [(int) round($cx + $px * cos($a) + $py * sin($a)), (int) round($cy - $px * sin($a) + $py * cos($a))];
        $kotak = fn (float $s): array => array_merge(...array_map(fn ($p) => $putar($p[0] * ($bw / 2 - $s), $p[1] * ($bh / 2 - $s)), [[-1, -1], [1, -1], [1, 1], [-1, 1]]));
        imagefilledpolygon($k, $kotak(0), $merah);
        imagefilledpolygon($k, $kotak(12), $navy);
        [$sx, $sy] = $putar(-$tw / 2, $th / 2);
        foreach ([0, 2, 4] as $g) {
            imagettftext($k, $uk, 5, $sx + $g, $sy, $merah, $font, $teks);
        }

        // Platform dan tanggal di kanan stempel; jaraknya dihitung dari sudut stempel terjauh agar tidak bertumpuk.
        $xi = max(array_filter($kotak(0), fn ($i) => $i % 2 === 0, ARRAY_FILTER_USE_KEY)) + 44;
        $yi = 290;
        foreach ([[$d['labelBeredar'], $d['platform']], [$d['labelTanggal'], $d['tanggal']]] as [$label, $nilai]) {
            if ($nilai === null) {
                continue;
            }
            self::tulis($k, 22, $xi, $yi, $emas, $font, self::potong($font, 22, $label, $w - $m - $xi));
            self::tulis($k, 30, $xi, $yi + 42, $putih, $font, self::potong($font, 30, $nilai, $w - $m - $xi), true);
            $yi += 96;
        }

        // Klaim dan fakta, diletakkan di tengah ruang antara kepala dan kaki.
        $s = $d['gambarSisi'];
        $tinggiKlaim = max(40 + count($d['klaim']) * 48, $s ? $s + 16 : 0);
        $tinggiPanel = 40 + 36 + count($d['judul']) * 58 + 12 + count($d['fakta']) * $d['faktaBaris'] + 28;
        // Mulai di bawah info tanggal; sepertiga sisa ruang di atas, sisanya di atas kaki, agar tidak ada celah besar di satu tempat.
        $y = 460 + (int) max(0, (690 - ($tinggiKlaim + 36 + $tinggiPanel)) / 3);

        self::tulis($k, 22, $m, $y + 22, $emas, $font, $d['labelKlaim']);
        imagefilledrectangle($k, $m, $y + 44, $m + 7, $y + 44 + count($d['klaim']) * 48 - 8, $merah);
        foreach ($d['klaim'] as $i => $baris) {
            self::tulis($k, 34, $m + 28, $y + 78 + $i * 48, $putih, $font, $baris);
        }
        if ($s) {
            // Bingkai merah 4 px, lalu cuplikan di dalamnya; sisi kanan bingkai sejajar margin.
            $gx = $w - $m - $s - 8;
            imagefilledrectangle($k, $gx, $y + 8, $gx + $s + 7, $y + $s + 15, $merah);
            imagecopyresampled($k, $d['gambar'], $gx + 4, $y + 12, 0, 0, $s, $s, 440, 440);
        }
        $y += $tinggiKlaim + 36;

        self::kotakBulat($k, $m, $y, $w - $m, $y + $tinggiPanel, 20, $panel);
        imagefilledrectangle($k, $m, $y + 20, $m + 7, $y + $tinggiPanel - 20, $emas);
        $tx = $m + 40;
        $ty = $y + 54;
        self::tulis($k, 22, $tx, $ty, $emas, $font, $d['labelFakta']);
        $ty += 20;
        foreach ($d['judul'] as $baris) {
            $ty += 58;
            self::tulis($k, 46, $tx, $ty, $putih, $font, $baris, true);
        }
        $ty += 12;
        foreach ($d['fakta'] as $baris) {
            $ty += $d['faktaBaris'];
            self::tulis($k, $d['faktaUkuran'], $tx, $ty, $putih, $font, $baris);
        }

        // Kaki: ajakan, tautan resmi, kode QR.
        $ajak = $d['ajakan'];
        imagefilledrectangle($k, $m, 1170, $w - $m, 1172, $emas);
        $ukuranAjak = 28;
        while ($ukuranAjak > 18 && self::lebar($font, $ukuranAjak, $ajak) > 740) {
            $ukuranAjak--;
        }
        self::tulis($k, $ukuranAjak, $m, 1220, $emas, $font, $ajak, true);
        self::tulis($k, 22, $m, 1262, $redup, $font, $d['labelKaki']);
        $ukuranUrl = 28;
        while ($ukuranUrl > 18 && self::lebar($font, $ukuranUrl, $d['urlTampil']) > 740) {
            $ukuranUrl--;
        }
        self::tulis($k, $ukuranUrl, $m, 1302, $putih, $font, $d['urlTampil']);

        $n = count($d['qr']);
        $sel = max(3, intdiv(150, $n + 4));
        $sisi = ($n + 4) * $sel;
        $qx = $w - $m - $sisi;
        $qy = 1190;
        imagefilledrectangle($k, $qx, $qy, $qx + $sisi - 1, $qy + $sisi - 1, $putih);
        foreach ($d['qr'] as $r => $baris) {
            foreach ($baris as $c => $gelap) {
                if ($gelap) {
                    imagefilledrectangle($k, $qx + ($c + 2) * $sel, $qy + ($r + 2) * $sel, $qx + ($c + 3) * $sel - 1, $qy + ($r + 3) * $sel - 1, $navy);
                }
            }
        }

        ob_start();
        imagepng($k);
        $png = ob_get_clean();

        return $png;
    }

    /** Teks tebal ditiru dengan menggambar dua kali (huruf variabel dipakai pada bobot normal). */
    private static function tulis(\GdImage $k, int $ukuran, int $x, int $y, int $warna, string $font, string $teks, bool $tebal = false): void
    {
        imagettftext($k, $ukuran, 0, $x, $y, $warna, $font, $teks);
        if ($tebal) {
            imagettftext($k, $ukuran, 0, $x + ($ukuran >= 40 ? 2 : 1), $y, $warna, $font, $teks);
        }
    }

    private static function kotakBulat(\GdImage $k, int $x1, int $y1, int $x2, int $y2, int $r, int $warna): void
    {
        imagefilledrectangle($k, $x1 + $r, $y1, $x2 - $r, $y2, $warna);
        imagefilledrectangle($k, $x1, $y1 + $r, $x2, $y2 - $r, $warna);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$ex, $ey]) {
            imagefilledellipse($k, $ex, $ey, 2 * $r, 2 * $r, $warna);
        }
    }

    private static function lebar(string $font, int $ukuran, string $teks): int
    {
        $b = imagettfbbox($ukuran, 0, $font, $teks);

        return $b[2] - $b[0];
    }

    /** Satu baris; dipotong dengan "…" bila melebihi lebar. */
    private static function potong(string $font, int $ukuran, string $teks, int $lebar): string
    {
        $teks = trim(preg_replace('/\s+/u', ' ', $teks));
        if (self::lebar($font, $ukuran, $teks) <= $lebar) {
            return $teks;
        }
        while ($teks !== '' && self::lebar($font, $ukuran, $teks.'…') > $lebar) {
            $teks = mb_substr($teks, 0, -1);
        }

        return rtrim($teks).'…';
    }

    /**
     * Bungkus kata per kata. Kata yang lebih lebar dari baris dipecah per huruf. Melebihi $maks baris:
     * baris terakhir dipotong dengan "…".
     *
     * @return list<string>
     */
    private static function bungkus(string $font, int $ukuran, string $teks, int $lebar, int $maks): array
    {
        $baris = [];
        $kini = '';

        foreach (preg_split('/\s+/u', trim($teks), -1, PREG_SPLIT_NO_EMPTY) as $kata) {
            while (self::lebar($font, $ukuran, $kata) > $lebar) {
                $n = mb_strlen($kata);
                while ($n > 1 && self::lebar($font, $ukuran, mb_substr($kata, 0, $n)) > $lebar) {
                    $n--;
                }
                if ($kini !== '') {
                    $baris[] = $kini;
                    $kini = '';
                }
                $baris[] = mb_substr($kata, 0, $n);
                $kata = mb_substr($kata, $n);
            }
            $coba = $kini === '' ? $kata : $kini.' '.$kata;
            if ($kini !== '' && self::lebar($font, $ukuran, $coba) > $lebar) {
                $baris[] = $kini;
                $kini = $kata;
            } else {
                $kini = $coba;
            }
        }
        if ($kini !== '') {
            $baris[] = $kini;
        }

        if (count($baris) > $maks) {
            $baris = array_slice($baris, 0, $maks);
            $baris[$maks - 1] = self::potong($font, $ukuran, $baris[$maks - 1].' …', $lebar);
        }

        return $baris ?: [''];
    }
}
