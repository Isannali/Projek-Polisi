<?php

namespace App\Support;

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Enums\StatusTiket;
use App\Enums\StatusVerifikasi;
use App\Models\Pengguna;
use App\Services\Wilayah\CakupanTiket;

/**
 * Satu-satunya definisi menu. Sidebar, navigasi bawah mobile, breadcrumb, label hak menu di
 * halaman Hak Akses, dan petunjuk halaman membaca dari sini. Urutan grup mengikuti alur kerja:
 * alert dipantau dan diverifikasi, tiket ditangani sampai tervalidasi, lalu kinerja dievaluasi.
 */
final class Menu
{
    /**
     * Slot navigasi bawah mobile. Tiap slot menampilkan item pertama yang boleh dibuka; null adalah tombol Menu.
     * Isi slot: [kunci item, label pendek, url khusus (boleh kosong)].
     */
    private const SLOT_MOBILE = [
        [['tiket', 'Tiket', '/tiket?status=aktif'], ['ringkasan', 'Ringkasan']],
        [['peta', 'Peta']],
        null,
        [['kpi', 'Kinerja']],
        [['alarm', 'Sentimen']],
    ];

    /** Arti angka pada badge sidebar, per kunci `hitung`. */
    private const KETERANGAN_HITUNG = [
        'alarm' => 'sentimen menunggu verifikasi atau menunggu dibuatkan tiket',
        'tiket' => 'tiket dalam wilayah Anda',
        // Sama dengan daftar /spkt: Terkirim dan Dalam penanganan.
        'spkt' => 'tiket menunggu atau sedang ditangani',
        'eskalasi' => 'tiket terlambat penanganan',
    ];

    public static function keteranganHitung(string $kunci): string
    {
        return self::KETERANGAN_HITUNG[$kunci] ?? '';
    }

    /**
     * @return list<array{judul: string, item: list<array<string, mixed>>}>
     */
    public static function struktur(): array
    {
        return [
            ['judul' => 'Pantau', 'item' => [
                // Tiga menu sendiri, bukan strip tab: Ringkasan sudah memuat peta kecil, Topik dan Peta halaman kerja tersendiri.
                ...[
                    self::item('ringkasan', '/ringkasan', ['ringkasan'], 'ic-grid', 'Ringkasan',
                        petunjuk: 'Saran sistem, grafik dan perkiraannya, sentimen yang perlu didahulukan, dan peta sebaran dalam satu layar.'),
                    // Data Sentimen dan Topik bertukar tempat (Revisi QC 9 Des 2026, REV-02).
                    self::induk('antrean', 'ic-alert', 'Data Sentimen', [
                        self::item('alarm', '/alarm', ['alarm'], 'ic-alert', 'Sentimen', Hak::MenuAlarm, terkait: ['alarm*', 'live'], hitung: 'alarm',
                            petunjuk: 'Periksa sentimen, lalu teruskan atau tandai tidak relevan.'),
                        // Disembunyikan sementara atas permintaan klien (1 Des 2026); nyalakan lewat EWS_ADUAN_TAMPIL.
                        ...(config('ews.aduan_tampil') ? [self::item('aduan', '/aduan', ['aduan*'], 'ic-flag', 'Aduan', Hak::AduanKelola,
                            petunjuk: 'Aduan dari kanal resmi. Lengkapi datanya, lalu buatkan tiket atau tolak dengan alasan.')] : []),
                        // Pindah dari bilah alat Topik (REV-04): kotak hasilnya tidak lagi mendorong daftar topik ke bawah.
                        self::item('ambil-data', '/ambil-data', ['ambil-data'], 'ic-clock', 'Ambil data', Hak::PengambilanManual,
                            // Matriks peran saja tidak cukup: selain Super Admin dan Owner perlu izin per akun (sama dengan rute).
                            izin: fn (Pengguna $p) => $p->punyaHak(Hak::PengambilanManual),
                            petunjuk: 'Ambil postingan sekarang tanpa menunggu jadwal otomatis per jam. Hasilnya masuk ke Topik dan memakai kredit.'),
                        self::item('ambil-mention', '/ambil-data/mention', ['ambil-data/mention'], 'ic-chat', 'Mention base',
                            petunjuk: 'Postingan dan komentar yang men-tag (@mention) akun resmi Polri di wilayah Anda.'),
                    ]),
                    self::item('peta', '/peta', ['peta'], 'ic-map-pin', 'Peta', Hak::MenuPeta, terkait: ['peta*'],
                        petunjuk: 'Jumlah postingan per wilayah. Pilih wilayah untuk melihat postingan dan tiket di sana.'),
                    // Sumber data (/isu) dilebur ke Topik: daftar lengkapnya tetap menyalakan tab ini.
                    self::item('topik', '/topik', ['topik', 'isu'], 'ic-trend', 'Topik', terkait: ['platform*', 'isu/*'],
                        petunjuk: 'Satu topik adalah satu kejadian yang dibahas banyak postingan (sumber data), dikelompokkan otomatis. Level topik mengikuti postingan yang levelnya paling tinggi. Rincian skor ada di halaman sentimen.'),
                ],
                // Isinya sudah ada di Ringkasan, Topik, dan Tiket; disembunyikan 4 Des 2026, nyalakan lewat EWS_PIMPINAN_TAMPIL.
                ...(config('ews.pimpinan_tampil') ? [self::induk('pimpinan', 'ic-briefcase', 'Pimpinan', [
                    self::item('pimpinan', '/dasbor/pimpinan', ['dasbor/pimpinan'], 'ic-briefcase', 'Prioritas pimpinan', Hak::MenuPimpinan,
                        petunjuk: 'Keadaan saat ini, tren sentimen Tinggi dan Kritis, dan tiket yang perlu didahulukan.'),
                    self::item('kapolri', '/dasbor/kapolri', ['dasbor/kapolri', 'dasbor/kapolri/*'], 'ic-check-shield', 'Ringkasan nasional', Hak::MenuKapolri,
                        petunjuk: 'Angka seluruh Indonesia dan pantauan per Polda. Pilih Polda untuk melihat Polres di bawahnya.'),
                ])] : []),
            ]],
            ['judul' => 'Tangani', 'item' => [
                // Piket SPKT mendarat di Baru masuk; peran lain di tab pertama yang boleh dibuka.
                self::induk('tiket', 'ic-ticket', 'Tiket', [
                    self::item('tiket', '/tiket', ['tiket*'], 'ic-ticket', 'Semua tiket', Hak::TiketLihat, hitung: 'tiket',
                        petunjuk: 'Tiket yang masih berjalan ada di atas, yang terbaru dulu. Buka tiket untuk menjalankan langkah Anda: mulai penanganan, catat hasil cek, unggah bukti, atau validasi.'),
                    self::item('spkt', '/spkt', ['spkt*'], 'ic-check-shield', 'Baru masuk', Hak::MenuSpkt, hitung: 'spkt',
                        petunjuk: 'Tiket yang baru masuk ke satuan Anda. Mulai penanganan sebelum batas penanganan, lalu disposisikan ke Polres lewat link penanganan.'),
                    self::item('eskalasi', '/eskalasi', ['eskalasi*'], 'ic-alert', 'Terlambat penanganan', Hak::MenuEskalasi, hitung: 'eskalasi', merah: true,
                        petunjuk: 'Tiket yang lewat batas waktu penanganan.'),
                    self::item('hoaks', '/hoaks', ['hoaks*'], 'ic-flag', 'Hoaks', Hak::HoaksKlarifikasi,
                        petunjuk: 'Tiket yang hasil ceknya hoaks. Tulis teks e-flyer klarifikasinya, lalu catat tempat publikasinya. Validasi lewat bukti penanganan tiket.'),
                ], utama: ['spkt', PeranKode::PiketSpkt]),
            ]],
            ['judul' => 'Evaluasi', 'item' => [
                self::item('kpi', '/kpi', ['kpi'], 'ic-gauge', 'Indeks Kinerja', Hak::MenuKpi, terkait: ['kpi*'],
                    petunjuk: 'Poin masuk indeks kinerja setelah tiket divalidasi. Pilih periode di atas untuk membandingkan satuan.'),
                // Penunjang keputusan tidak lagi di menu (4 Desember 2026: isinya sama dengan Ringkasan); halaman /keputusan tetap ada untuk tautan lama.
                // Laporan hanya dua unduhan: harian dan bulanan (permintaan 4 Desember 2026). Rekap penanganan (/laporan/penanganan)
                // dan susun rekap (/admin/rekap) tidak lagi di menu; halamannya tetap ada untuk tautan lama.
                self::item('laporan', '/laporan', ['laporan'], 'ic-doc', 'Laporan', Hak::MenuLaporan, terkait: ['laporan*', 'rekap*', 'admin/rekap*'],
                    petunjuk: 'Unduh laporan harian dan bulanan dalam bentuk PDF.'),
            ]],
            // Pengaturan akun pribadi dibuka lewat chip nama di bawah sidebar, untuk semua peran (4 Des 2026).
            ['judul' => 'Administrasi', 'item' => [
                self::induk('admin-pengguna', 'ic-user', 'Pengguna & hak', [
                    self::item('admin-akun', '/admin/akun', ['admin/akun*'], 'ic-user', 'Akun', superAdmin: true),
                    self::item('admin-hak', '/admin/hak-akses', ['admin/hak-akses*'], 'ic-check-shield', 'Hak akses', superAdmin: true),
                ]),
                self::item('admin-log', '/admin/log', ['admin/log'], 'ic-clock', 'Log aktivitas', superAdmin: true,
                    petunjuk: 'Siapa menambah, mengubah, atau menghapus data, kapan, dan dari alamat IP mana. Terbaru di atas.'),
                // Polda mengelola satuan bawahannya lewat SatuanKelola; Master Data nasional lewat AdminSatuan.
                self::item('admin-satuan', '/admin/satuan', ['admin/satuan*'], 'ic-grid', 'Master Data', [Hak::AdminSatuan, Hak::SatuanKelola]),
                // Disembunyikan sementara atas permintaan klien (1 Des 2026); nyalakan lewat EWS_BERITA_TAMPIL.
                ...(config('ews.berita_tampil') ? [self::item('admin-berita', '/admin/berita', ['admin/berita*'], 'ic-doc', 'Berita', Hak::AdminBerita)] : []),
                // Tab disusun menurut tugas, satu urusan satu tempat (4 Des 2026). Pengaturan sistem yang dulu tersebar di
                // Pengaturan dan Master Data pindah ke sini; rute lama tetap jalan.
                self::induk('admin-sistem', 'ic-settings', 'Sistem', [
                    self::item('admin-konfigurasi', '/admin/konfigurasi', ['admin/konfigurasi'], 'ic-settings', 'Kata kunci', Hak::AdminKonfigurasi),
                    self::item('admin-parameter', '/admin/parameter', ['admin/parameter*'], 'ic-settings', 'Sentimen', Hak::AdminParameter),
                    self::item('admin-aturan', '/admin/aturan', ['admin/aturan*'], 'ic-settings', 'Poin & tiket', Hak::AdminParameter),
                    self::item('admin-pengambilan', '/admin/pengambilan', ['admin/pengambilan'], 'ic-settings', 'Pengambilan data', Hak::AdminKonfigurasi),
                    self::item('admin-pengambilan-kredit', '/admin/pengambilan/kredit', ['admin/pengambilan/kredit'], 'ic-settings', 'Kredit', Hak::AdminKonfigurasi),
                    self::item('admin-pengambilan-data', '/admin/pengambilan/data', ['admin/pengambilan/data'], 'ic-settings', 'Data masuk', Hak::AdminKonfigurasi),
                    self::item('admin-konfigurasi-ai', '/admin/konfigurasi/ai', ['admin/konfigurasi/ai*'], 'ic-settings', 'Autonomus', Hak::AdminKonfigurasi),
                    self::item('admin-arsip', '/admin/arsip', ['admin/arsip*'], 'ic-settings', 'Tiket & arsip', Hak::AdminParameter),
                ]),
            ]],
            // Untuk semua peran: cara angka dihitung, alur kerja, dan menu tempat mengubah setelannya.
            ['judul' => 'Bantuan', 'item' => [
                self::item('bantuan', '/bantuan', ['bantuan'], 'ic-help', 'Bantuan',
                    petunjuk: 'Cari cara mengerjakan sesuatu. Tiap langkah ada gambarnya.'),
            ]],
        ];
    }

    /** Grup dan item yang boleh dilihat pengguna; grup kosong dibuang. */
    public static function untuk(Pengguna $pengguna): array
    {
        $hak = $pengguna->daftarHak();
        $superAdmin = $pengguna->punyaPeran(PeranKode::SuperAdmin);
        // Aturan tambahan `izin` sama dengan pemeriksaan di controller, supaya menu tidak mengarah ke 403.
        $boleh = fn (array $item) => ($item['superAdmin'] ? $superAdmin
                : ($item['hak'] === null || collect(self::daftarHak($item))->contains(fn (Hak $h) => in_array($h->value, $hak, true))))
            && ($item['izin'] === null || call_user_func($item['izin'], $pengguna));

        // Induk tampil bila ada tab yang boleh dibuka; tautannya ke tab `utama` untuk peran itu, selain itu tab pertama.
        $saring = function (array $item) use ($boleh, $pengguna, $superAdmin): ?array {
            if ($item['tab'] === []) {
                return $boleh($item) ? $item : null;
            }
            $tab = array_values(array_filter($item['tab'], $boleh));

            return $tab === [] ? null : ['tab' => $tab, 'url' => (($item['utama'] && $pengguna->punyaPeran($item['utama'][1]) ? collect($tab)->firstWhere('kunci', $item['utama'][0]) : null) ?? $tab[0])['url']] + $item;
        };

        return array_values(array_filter(array_map(
            fn (array $grup) => ['judul' => $grup['judul'], 'item' => array_values(array_filter(array_map($saring, $grup['item'])))],
            self::struktur(),
        ), fn (array $grup) => $grup['item'] !== []));
    }

    /** Induk menu halaman yang sedang dibuka bila punya dua tab atau lebih yang boleh dibuka; null bila bukan halaman bertab. */
    public static function tab(Pengguna $pengguna): ?array
    {
        foreach (self::untuk($pengguna) as $grup) {
            foreach ($grup['item'] as $item) {
                if (count($item['tab']) > 1 && self::aktif($item)) {
                    return $item;
                }
            }
        }

        return null;
    }

    /** Angka badge per kunci `hitung`, dihitung sekali per permintaan untuk sidebar dan strip tab. */
    public static function jumlah(Pengguna $pengguna): array
    {
        if ($simpan = request()->attributes->get('menu.jumlah')) {
            return $simpan;
        }
        $cakupan = app(CakupanTiket::class);
        $jumlah = [
            // Alert menunggu verifikasi dalam cakupan (tampilan bawaan /alarm); bagian kedua disebut di catatan /alarm.
            'alarm' => $cakupan->isu($pengguna)->where('status_verifikasi', StatusVerifikasi::Menunggu->value)->count()
                // Command Center juga menunggu alert yang sudah dikirim sebagai peringatan dini dan belum bertiket.
                + ($pengguna->punyaHak(Hak::TiketBuat) ? $cakupan->isu($pengguna)->where('status_verifikasi', StatusVerifikasi::Dikirim->value)->whereDoesntHave('tiket')->count() : 0),
            // Sama dengan chip Semua di tab Semua tiket.
            'tiket' => $cakupan->tiket($pengguna)->count(),
            'spkt' => $cakupan->tiket($pengguna)->whereIn('status', ['terkirim', 'dalam_penanganan'])->count(),
            'eskalasi' => $cakupan->tiket($pengguna)->whereNotIn('status', StatusTiket::nilaiSelesai())->where('sla_batas_at', '<', now())->count(),
        ];
        request()->attributes->set('menu.jumlah', $jumlah);

        return $jumlah;
    }

    /** Badge sidebar memakai tab tujuan menu (Semua tiket = jumlah keseluruhan), bukan tab merah yang hanya sebagian. */
    public static function lencana(array $item, array $jumlah): array
    {
        return collect($item['tab'])->firstWhere('url', $item['url']) ?? $item;
    }

    /** @return list<?array{kunci: string, url: string, ikon: string, label: string, aktif: bool}> null = tombol Menu */
    public static function mobile(Pengguna $pengguna): array
    {
        // Tab menimpa induk berkunci sama, supaya slot menyala hanya di halamannya sendiri.
        $tersedia = collect(self::untuk($pengguna))->flatMap(fn (array $grup) => $grup['item'])->flatMap(fn (array $item) => [$item, ...$item['tab']])->keyBy('kunci');
        $hasil = [];
        foreach (self::SLOT_MOBILE as $slot) {
            if ($slot === null) {
                $hasil[] = null;

                continue;
            }
            foreach ($slot as $pilihan) {
                if ($item = $tersedia->get($pilihan[0])) {
                    $hasil[] = ['kunci' => $item['kunci'], 'url' => $pilihan[2] ?? $item['url'], 'ikon' => $item['ikon'], 'label' => $pilihan[1], 'aktif' => self::cocok($item)];
                    break;
                }
            }
        }

        return $hasil;
    }

    /** Peran yang boleh memverifikasi alert atau membuat tiket; selain itu halaman alert hanya untuk dibaca. */
    public static function bisaBertindakAlert(): bool
    {
        $pengguna = auth()->user();

        return (bool) ($pengguna?->punyaHak(Hak::IsuVerifikasi) || $pengguna?->punyaHak(Hak::TiketBuat));
    }

    public static function aktif(array $item): bool
    {
        return request()->is(...$item['aktif']);
    }

    /** Nama grup untuk breadcrumb halaman yang sedang dibuka. */
    public static function bagian(): string
    {
        foreach (self::struktur() as $grup) {
            foreach ($grup['item'] as $item) {
                if (self::cocok($item)) {
                    return $grup['judul'];
                }
            }
        }

        return 'Akun';
    }

    /**
     * Tujuan tombol Kembali: halaman induk, bukan halaman sebelumnya (permintaan 16 Des 2026; menggantikan Referer dan
     * history.back). Setelah membuat tiket dari Data Sentimen, Kembali di rincian tiket membuka daftar Tiket, bukan Data Sentimen.
     * Induk = $tetap (@section('kembali') halaman), atau dari menu: halaman utama menu -> Ringkasan, rincian -> menu yang alamatnya
     * awalan terpanjang (/tiket/9 -> /tiket), lalu pola menu terkait (/isu/12 -> /topik), selain itu Ringkasan.
     * Saringan daftar induk ikut hanya bila pengguna datang dari daftar induk itu sendiri. Ringkasan (acuan baku) tanpa tombol.
     */
    public static function kembali(?string $tetap = null): ?string
    {
        $jalur = '/'.trim(request()->path(), '/');
        if ($jalur === '/ringkasan') {
            return null;
        }
        $induk = $tetap ?: self::indukHalaman($jalur);
        $asal = parse_url((string) request()->headers->get('referer'));
        if (! str_contains($induk, '?') && ($asal['host'] ?? null) === request()->getHost()
            && '/'.trim($asal['path'] ?? '', '/') === $induk && filled($asal['query'] ?? null)) {
            return $induk.'?'.$asal['query'];
        }

        return $induk;
    }

    private static function indukHalaman(string $jalur): string
    {
        $alamat = collect(self::rata())->map(fn (array $p) => $p[1]['url'])->unique();
        if ($alamat->contains($jalur)) {
            return '/ringkasan';
        }
        $awalan = $alamat->filter(fn (string $u) => str_starts_with($jalur, rtrim($u, '/').'/'))->sortByDesc(fn (string $u) => strlen($u))->first();
        if ($awalan) {
            return $awalan;
        }
        foreach (self::rata() as [, $item]) {
            if ($item['url'] !== '/ringkasan' && self::cocok($item)) {
                return $item['url'];
            }
        }

        return '/ringkasan';
    }

    /** Petunjuk hanya muncul di halaman utama menu, tidak di halaman rinciannya. */
    public static function petunjuk(): ?string
    {
        foreach (self::rata() as [, $item]) {
            if ($item['petunjuk'] !== null && request()->is(ltrim($item['url'], '/'))) {
                return $item['petunjuk'];
            }
        }

        return null;
    }

    /** Label menu untuk hak menu, dipakai halaman Hak Akses supaya namanya sama dengan sidebar. */
    public static function label(Hak $hak): ?string
    {
        foreach (self::rata() as [$induk, $item]) {
            if (in_array($hak, self::daftarHak($item), true)) {
                return $induk['label'] === $item['label'] ? $item['label'] : $induk['label'].' › '.$item['label'];
            }
        }

        return null;
    }

    /** @return list<array{0: array, 1: array}> [induk, item] untuk setiap item tanpa tab dan setiap tab */
    private static function rata(): array
    {
        $hasil = [];
        foreach (self::struktur() as $grup) {
            foreach ($grup['item'] as $induk) {
                foreach ($induk['tab'] ?: [$induk] as $item) {
                    $hasil[] = [$induk, $item];
                }
            }
        }

        return $hasil;
    }

    /** @return list<Hak> (array) pada enum memberi properti name/value, bukan daftar. */
    private static function daftarHak(array $item): array
    {
        return $item['hak'] === null ? [] : (is_array($item['hak']) ? $item['hak'] : [$item['hak']]);
    }

    private static function cocok(array $item): bool
    {
        return request()->is(...$item['aktif']) || ($item['terkait'] !== [] && request()->is(...$item['terkait']));
    }

    /** @param Hak|list<Hak>|null $hak salah satu hak cukup untuk membuka menu */
    private static function item(string $kunci, string $url, array $aktif, string $ikon, string $label, Hak|array|null $hak = null, array $terkait = [],
        ?string $hitung = null, bool $merah = false, bool $superAdmin = false, ?string $petunjuk = null, \Closure|array|null $izin = null, array $tab = [], ?array $utama = null): array
    {
        return compact('kunci', 'url', 'aktif', 'terkait', 'ikon', 'label', 'hak', 'superAdmin', 'hitung', 'merah', 'petunjuk', 'izin', 'tab', 'utama');
    }

    /**
     * Menu induk yang halamannya tampil sebagai tab. Pola aktif dan terkaitnya gabungan pola tab, jadi rute lama
     * tetap menyalakan induknya. Url dan daftar tab disaring per pengguna di untuk().
     */
    private static function induk(string $kunci, string $ikon, string $label, array $tab, ?array $utama = null): array
    {
        return self::item($kunci, $tab[0]['url'], array_merge(...array_column($tab, 'aktif')), $ikon, $label,
            terkait: array_merge(...array_column($tab, 'terkait')), tab: $tab, utama: $utama);
    }
}
