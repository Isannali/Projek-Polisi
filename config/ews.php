<?php

/*
 * Nilai awal Potensi Viral. Semua angka di sini usulan dari docs/fase-a/A4-bobot-ambang-kata-kunci.md
 * dan belum disetujui Mabes. Setelah disetujui, nilai tersimpan di tabel bobot_ews,
 * ambang_level, dan pengaturan lebih diutamakan daripada file ini.
 */

return [

    /* Ambang skor leksikon untuk label sentimen. Default mempertahankan skala saat ini. */
    'sentimen' => [
        'ambang_negatif' => -1,
        'ambang_positif' => 1,
    ],

    /*
     * Batas bawah engagement satu postingan per level. Keputusan 29 November 2026 menggantikan ambang
     * skor 0–100. Angka awal usulan. Kritis juga butuh sentimen negatif. Dapat diubah di menu Konfigurasi.
     */
    'ambang_engagement' => [
        'rendah' => 0,
        'sedang' => 1000,
        'tinggi' => 10000,
        'kritis' => 100000,
    ],

    /*
     * Skor Potensi Viral (notulen 1 Desember 2026): porsi negatif tiap indikator dikali bobotnya, 0–100.
     * Komentar = % komentar negatif; tayangan dan share = % yang jatuh di postingan negatif.
     * Level dari skor: Sedang mulai 15, Tinggi 30, Kritis 50; di bawahnya Rendah. Ambang diubah di menu Parameter.
     */
    'skor_ews' => [
        // Keputusan 2 Desember 2026: narasi postingan (label Autonomus) ikut dihitung, supaya postingan bernarasi positif
        // yang komentarnya negatif tidak langsung Kritis.
        'bobot' => ['narasi' => 0.50, 'komentar' => 0.30, 'share' => 0.15, 'tayangan' => 0.05], // urutan ini juga urutan baris di tabel rincian skor
        'kritis' => 50,
        'tinggi' => 30,
        'sedang' => 5,
    ],

    /** Kata yang menaikkan alert ke Tinggi bila ada di postingan teratas (dikelola di Admin > Parameter). */
    'kata_berisiko' => 'kerusuhan,ricuh,bentrok,dibakar,tewas,meninggal,penembakan,ditembak,pembunuhan,dibunuh,korban jiwa,anarkis,amuk massa,penjarahan',

    /*
     * Jalur kedua menuju Kritis (keputusan 29 November 2026): total tayangan isu di atas batas dan porsi
     * postingan negatifnya minimal sekian persen. Angka usulan, menunggu persetujuan Mabes.
     */
    'tinggi_tayangan' => 50000,
    'kritis_tayangan' => [
        'di_atas' => 100000,
        'negatif_minimal_persen' => 5,
    ],

    /*
     * Poin respons jajaran (blueprint 27 November 2026 hlm 7: "usulan interval KPI tanpa celah",
     * masih menunggu pengesahan). Durasi = ditutup − ditugaskan. Tiap baris berlaku untuk durasi
     * di bawah `kurang_dari_detik`; 180 menit tepat masih 1 poin.
     */
    'kpi_versi' => 'blueprint-2026-11-27',
    'poin_respons' => [
        ['kurang_dari_detik' => 900, 'poin' => 10, 'label' => 'Kurang dari 15 menit'],
        ['kurang_dari_detik' => 3600, 'poin' => 7, 'label' => '15 sampai di bawah 60 menit'],
        ['kurang_dari_detik' => 7200, 'poin' => 5, 'label' => '60 sampai di bawah 120 menit'],
        ['kurang_dari_detik' => 10801, 'poin' => 1, 'label' => '120 sampai 180 menit'],
    ],
    'poin_di_atas_tiga_jam' => -5,
    'bonus_kolaborasi' => 5,

    /*
     * Scrap Now menjalankan siklus pengambilan langsung di belakang respons web. Matikan (false) bila
     * hanya run terjadwal GitHub Actions yang boleh mengambil data; tombol lalu hanya menaruh antrean.
     */
    'penarikan_langsung' => env('EWS_PENARIKAN_LANGSUNG', true),

    /* Ambil data manual (Sekali ambil, ambil cepat 5/10/15 menit, Specific, mention, ambil ulang) per hari WIB, dihitung gabungan. Jadwal per jam tidak dihitung. */
    'scrap_manual_per_hari' => (int) env('EWS_SCRAP_MANUAL_PER_HARI', 2),

    /* Usulan kata kunci baru (Konfigurasi): frasa harus muncul di minimal sekian postingan dalam 7 hari. */
    'rekomendasi' => ['minimal_postingan' => 3],

    /* Kesehatan kata kunci (Konfigurasi): jendela hitung, masa "baru", dan batas "berisik" (alert tidak relevan). */
    'kesehatan_kata' => ['hari' => 7, 'jam_baru' => 2, 'minimal_alert_berisik' => 5, 'batas_tidak_relevan' => 0.7],

    /* Batas kata kunci aktif (semua kelompok). Mau pakai kata baru saat penuh: ganti salah satu kata aktif. */
    'kata_kunci_maks_aktif' => 12,

    // Pencarian mention akun resmi (@handle) bergilir tiap siklus terjadwal; 0 = mati. Kata kuncinya kata kunci sistem
    // yang tidak aktif supaya tidak ikut rotasi kata kunci biasa dan tidak tampil di halaman Kata kunci.
    // kapolri: kata dipisah koma untuk baris khusus Kapolri di Mention base (postingan/komentar yang menyebut salah satunya);
    // Bukan "suyudi" saja: nama itu juga dipakai tempat lain (RS Suyudi Paciran). "ario seto"/"arioseto" mencakup nama lengkap
    // dan @suyudiarioseto. kapolri_nama: nama di label baris, juga dicocokkan dengan kotak cari. Ganti keduanya bila pejabatnya berganti.
    'mention' => ['kata' => 'Mention akun resmi', 'akun_per_putaran' => (int) env('EWS_MENTION_AKUN_PER_PUTARAN', 3),
        'kapolri' => env('EWS_MENTION_KAPOLRI', 'kapolri,ario seto,arioseto'), 'kapolri_nama' => env('EWS_MENTION_KAPOLRI_NAMA', 'Suyudi Ario Seto'),
        // Pencarian Kapolri tiap siklus terjadwal di semua platform aktif (kata kunci sistem kapolri_kata, di luar rotasi), memakai jatah
        // kredit jam itu lebih dulu. kapolri_cari kosong = mati. Postingan negatif yang menyebut Kapolri dan terbit dalam kapolri_segar_jam
        // langsung diberitahukan ke Command Center Mabes, tanpa menunggu level Tinggi.
        'kapolri_kata' => 'Kapolri', 'kapolri_cari' => env('EWS_MENTION_KAPOLRI_CARI', 'kapolri,ario seto'), 'kapolri_segar_jam' => (int) env('EWS_MENTION_KAPOLRI_SEGAR_JAM', 6)],

    /* Jumlah berkas bukti maksimal dalam satu kali kirim (web dan link penanganan). */
    'maks_berkas_unggah' => 10,

    /* Jenis tindakan kepolisian pada bukti penyelesaian. */
    'jenis_tindakan' => [
        'klarifikasi_resmi' => 'Klarifikasi resmi',
        'patroli' => 'Patroli',
        'sambang' => 'Sambang',
        'penghentian' => 'Penghentian kejadian',
        'proses_hukum' => 'Laporan atau proses hukum',
        'lainnya' => 'Lainnya',
    ],

    /* Masa berlaku link penanganan ber-PIN. */
    'disposisi_berlaku_jam' => 168,

    /*
     * Poin penyelesaian: dari tiket terkirim sampai bukti penyelesaian (rilis atau tindakan kepolisian).
     * Angka usulan untuk demo, belum disetujui Mabes.
     */
    'poin_penyelesaian' => [
        ['maks_menit' => 60, 'poin' => 10],
        ['maks_menit' => 180, 'poin' => 7],
        ['maks_menit' => 360, 'poin' => 5],
        ['maks_menit' => 1440, 'poin' => 1],
    ],
    'poin_penyelesaian_lewat' => -5,

    /*
     * Sumber konten. `driver` menunjuk ke kelas adapter di App\Services\Ingesti.
     * Sampai akses platform dan penyedia data ditetapkan (A3), gunakan `fake`.
     */
    /*
     * Pembagian batas kredit harian (apify_batas_harian_usd). Konten dan pantau viral dijatah per jam (harian / 24):
     * pengambilan terjadwal paling banyak porsi konten, pantau viral sampai konten + pantau. Komentar tidak dijatah per
     * jam (satu postingan bisa lebih mahal dari jatah sejam) tetapi paling banyak porsi komentar dari batas harian.
     * Pantau live (tiap 5 menit) punya jatah sendiri, di luar jatah jam, supaya tidak memakan pengambilan dan pantau
     * viral. Halaman /live belum dipakai (10 Des 2026), jadi jatahnya 0 dan pantau live tidak berjalan; bila mulai
     * dipakai, isi bagiannya dan kurangi komentar sebesar itu supaya jumlahnya tetap 1.
     */
    'anggaran' => ['konten' => 0.7, 'pantau' => 0.1, 'komentar' => 0.2, 'live' => 0.0],
    // Jatah postingan baru per wilayah di siklus terjadwal (JatahWilayah): porsi Mabes (tanpa wilayah) dari total harian;
    // sisanya dibagi rata ke Polda. 50/jam x 24 = 1.200: Mabes 120, tiap Polda 30 bila ada 36 Polda (7 Des 2026).
    'jatah_wilayah' => ['mabes' => 0.1],
    // Batas kredit per hari mencakup pengambilan data dan autonomus (permintaan 7 Des 2026): porsi ini untuk biaya autonomus, sisanya
    // untuk pengambilan data. Biaya autonomus dihitung dari token yang dilaporkan penyedia x harga per sejuta token (USD) di bawah;
    // cocokkan harga dengan halaman harga penyedia. Porsi 0 = autonomus tidak dibatasi biaya dan pengambilan data memakai seluruh batas.
    'anggaran_ai' => [
        'porsi' => (float) env('EWS_ANGGARAN_AI', 0.2),
        'harga_usd_per_juta' => ['masuk' => (float) env('EWS_AI_HARGA_MASUK', 0.28), 'keluar' => (float) env('EWS_AI_HARGA_KELUAR', 0.42)],
    ],
    // Bagian batas kredit per hari untuk Ambil data sekarang dan sesi 5/10/15 menit, pengambilan data dan autonomusnya: satu jatah
    // nasional per hari. Sisanya untuk pengambilan terjadwal dan autonomusnya, dibagi per jam (keputusan 10 Des 2026).
    'anggaran_manual' => (float) env('EWS_ANGGARAN_MANUAL', 0.2),
    // Kenaikan batas kredit per hari untuk satu tanggal WIB, bentuk "2026-12-10:15" (USD). Hanya berlaku di tanggal itu dan
    // tidak pernah menurunkan batas; besoknya kembali ke parameter apify_batas_harian_usd tanpa perlu dihapus. Kosong = tidak ada.
    'batas_harian_sementara' => env('EWS_BATAS_HARIAN_SEMENTARA'),

    'sumber' => [
        // Kredit diarahkan ke tempat keluhan warga paling banyak ditemukan, memakai label sentimen dari Autonomus.
        // Semua platform tetap diambil tiap siklus. Jatah kredit konten jam itu dibagi per platform sebanding dengan
        // postingan baru berlabel negatif per item yang dibayar (24 jam terakhir); tiap platform paling sedikit bobot_minimal.
        // Kata kunci diurutkan per tingkat menurut bagian postingannya (media sosial, sekian hari terakhir) yang berlabel
        // negatif: tingkat atas diambil dulu, sehingga bila jatah platform habis yang tertinggal adalah yang jarang berisi keluhan.
        'hemat' => [
            'mentah_minimal' => 200, 'bobot_minimal' => 0.08,
            // Layanan pengambilan data menolak run di bawah 0,01 dolar; tiap platform dijamin sekian per jam supaya tetap terambil (4 Des 2026).
            'jatah_minimal_usd' => 0.02,
            'kata' => ['hari' => 3, 'minimal' => 20, 'tingkat' => [0.10, 0.05]],
        ],
        'driver' => env('EWS_SUMBER_DRIVER', 'fake'),
        'jendela_kecepatan_jam' => 2,
        'rutin_lookback_jam' => 36,
        // Hasil per kata kunci diatur di menu Parameter (apify_maks_item).
        // Media online dan YouTube diberi jatah lebih kecil dari media sosial (data baru lebih banyak di X, Instagram,
        // Facebook, Threads): paling banyak sekian hasil per kata kunci per siklus. Platform lain ikut apify_maks_item.
        'jatah_per_kata' => [
            'media_online' => (int) env('EWS_MEDIA_ONLINE_PER_KATA', 3),
            'youtube' => (int) env('EWS_YOUTUBE_PER_KATA', 3),
        ],
        // Putaran rutin mengambil berita langsung dari RSS Google News (gratis, tanpa kredit pengambilan data). Diukur 2 Des 2026:
        // aktor berbayar memberi 4 berita untuk "polisi", RSS 80 dalam satu jam. Aktor tetap jadi cadangan bila RSS ditolak.
        'berita_rss' => (bool) env('EWS_BERITA_RSS', false),
        // Berita terbaru yang disimpan per kata kunci per putaran dari RSS.
        'berita_rss_per_kata' => (int) env('EWS_BERITA_RSS_PER_KATA', 10),
        // Ikut membaca RSS media nasional (services.rss_berita.feeds) bersama RSS Google News; gratis, tanpa kredit.
        'rss_situs' => (bool) env('EWS_RSS_SITUS', false),
        // Platform media sosial yang menerima operator OR dan kurung di kueri (misalnya "x"), dipisah koma. Kosong: tiap
        // kata kunci memakai satu istilah utama bergiliran per jam. Nyalakan per platform setelah satu putaran terbukti benar.
        'kueri_or' => array_values(array_filter(array_map('trim', explode(',', (string) env('EWS_KUERI_OR', ''))))),
        // Naik kelas: tema yang jumlah beritanya dalam satu jam sekian kali rata-rata jam yang sama (7 hari) mengisi slot
        // giliran putaran berikutnya. Diukur dari berita gratis; paling sedikit sekian berita dan sekian hari data pembanding.
        'naik_kelas' => [
            'kali' => (float) env('EWS_NAIK_KELAS_KALI', 3),
            'min_berita' => (int) env('EWS_NAIK_KELAS_MIN', 5),
            'min_hari' => (int) env('EWS_NAIK_KELAS_MIN_HARI', 3),
        ],
        // Jatah yang dipotong di atas dibagi rata ke platform ini (lihat JatahPlatform), supaya total permintaan tetap.
        'jatah_dialihkan_ke' => ['x', 'instagram', 'facebook', 'threads'],
        // Yang dipantau suara warga (keputusan 3 Des 2026): unggahan akun resmi Polda/Polres sendiri tidak disimpan.
        // Warga yang menyebut akun resmi tetap masuk. Matikan bila unggahan akun resmi dan komentarnya perlu dipantau lagi.
        'lewati_akun_instansi' => (bool) env('EWS_LEWATI_AKUN_INSTANSI', true),
        // Hasil maksimal dalam satu run berdaftar kata kunci; selebihnya dipecah jadi beberapa run.
        'hasil_per_run' => 500,
        // Target postingan baru per siklus terjadwal (per jam): kata bergiliran × platform × 1 hasil.
        'baru_per_jam' => (int) env('EWS_BARU_PER_JAM', 50),
        // Jumlah run pengambilan data satu-kueri (Instagram, Facebook, media online) yang berjalan bersamaan dalam satu gelombang.
        'konkurensi' => (int) env('EWS_KONKURENSI', 5),
    ],

    /*
     * Pantau viral (ews:pantau-viral). Biaya naik sebanding `maks`. Perkiraan per cek: X $0,0035, Facebook
     * dan YouTube sekitar $0,003, Threads $0,0025, TikTok $0,0015, Instagram $0,0006.
     */
    'pantau' => [
        'maks' => (int) env('EWS_PANTAU_MAKS', 50),
        'umur_hari' => 7,
        'kali_lipat' => 2,
        'kenaikan_interaksi' => 50,
        'kenaikan_tayangan' => 5000,
        // Rumus potensi viral (PotensiViral): laju sejak terbit diperkirakan sekian jam ke depan; sampai batas viral = potensi viral.
        'proyeksi_jam' => 12,
    ],

    /*
     * Komentar negatif per postingan (diambil saat pantau viral). Berbayar: mati sampai dinyalakan di menu
     * Parameter. Selama mati, level dihitung dengan aturan interaksi dan tayangan. Level dari persen komentar
     * negatif; angka ambangnya usulan yang menunggu persetujuan.
     */
    'komentar' => [
        'aktif' => (bool) env('EWS_KOMENTAR_AKTIF', false),
        // Persen komentar negatif dari komentar positif + negatif (netral diabaikan); berlaku "minimal".
        'kritis_persen' => 50,
        'tinggi_persen' => 40,
        'sedang_persen' => 25,
        // Komentar bersentimen sebanyak ini dulu baru persennya dipakai; postingan dengan komentar lebih sedikit tidak diambil.
        'minimal' => 20,
        // Frasa dipisah koma. Postingan yang memuat semua kata salah satu frasa selalu diambil komentarnya (didahulukan,
        // tanpa syarat komentar minimal dan tanpa harus negatif), supaya komentar negatif tentang pimpinan Polri terbaca.
        // Batas per postingan, per putaran, dan anggaran tetap berlaku. Ganti bila pejabatnya berganti.
        'wajib_kata' => env('EWS_KOMENTAR_WAJIB_KATA', 'kapolri suyudi'),
        // 30 per pengecekan: komentar postingan terpenting terkumpul bertahap sampai maks_per_postingan.
        'per_postingan' => 30,
        // Total komentar yang ditagih per postingan seumur pemantauan.
        'maks_per_postingan' => 100,
        'anggaran_bulanan_idr' => 1000000,
        // Harga pengambilan data per 1.000 komentar (USD), konservatif dari halaman harga penyedia, Desember 2026.
        'harga_per_1000_usd' => ['tiktok' => 5.0, 'instagram' => 2.3, 'facebook' => 1.4, 'youtube' => 0.9, 'x' => 0.4, 'threads' => 2.5],
        'postingan_per_putaran' => 10,
        // Tambahan komentar negatif sejak pengecekan sebelumnya yang dianggap melonjak.
        'kenaikan' => 10,
        'aktor' => [
            'x' => 'apisamurai~x-twitter-scraper',
            'instagram' => 'apify~instagram-comment-scraper',
            'tiktok' => 'clockworks~tiktok-comments-scraper',
            'facebook' => 'apify~facebook-comments-scraper',
            'youtube' => 'streamers~youtube-comments-scraper',
            'threads' => 'logical_scrapers~threads-post-scraper',
        ],
    ],

    /*
     * Pantau live (ews:pantau-live). Akun diatur di halaman /live. Perkiraan per cek: akun TikTok $0,003;
     * kanal YouTube $0,005 ditambah $0,001 per komentar.
     */
    'live' => [
        'komentar_per_cek' => (int) env('EWS_LIVE_KOMENTAR', 40),
        'detik_pantau' => (int) env('EWS_LIVE_DETIK', 30),
        'negatif_minimal' => 3,
        'negatif_rasio' => 0.3,
    ],

    /* Polda yang konten media sosialnya disimpan (kode Master Data, dipisah koma); SEMUA = seluruh Indonesia.
       Bawaan SEMUA sejak 2 Desember 2026: kerusuhan Kaimana sempat dibuang karena Poldanya di luar daftar.
       Diubah di menu Parameter. */
    'wilayah_pengambilan' => env('EWS_WILAYAH_PENGAMBILAN', 'SEMUA'),

    'interval_jam' => env('EWS_INTERVAL_JAM', 1),

    /*
     * Batas waktu respons tiket (jam). PRD belum menetapkan angka; 24 jam usulan, masuk A2.
     */
    'sla_jam' => env('EWS_SLA_JAM', 24),

    /*
     * Lonjakan isu (PRD 5 fase 1.4). Usulan: jendela 2 jam dibanding basis 24 jam; minimal 10 mention
     * dan minimal 3 kali rata-rata basis. Belum disetujui, masuk A2.
     */
    'anomali' => [
        'jendela_jam' => 2,
        'basis_jam' => 24,
        'minimal_mention' => 10,
        'rasio' => 3,
    ],

    /* Pengingat sebelum batas waktu (menit). Usulan, masuk A2. */
    'sla_peringatan_menit' => env('EWS_SLA_PERINGATAN_MENIT', 60),

    /* Batas Command Center membuat tiket sejak peringatan dini dikirim (menit). Usulan, belum ditetapkan PRD. */
    'tiket_batas_menit' => env('EWS_TIKET_BATAS_MENIT', 60),

    /* Nilai satu token dalam rupiah. Pengguna hanya melihat token; angka ini tidak boleh tampil di UI atau API. */
    // Kredit paket 3 bulan (parameter kredit_paket); terpakai dihitung dari kumulatif snapshot akun pengambilan data.
    'kredit_paket' => (int) env('EWS_KREDIT_PAKET', 0),
    'token' => ['rupiah_per_token' => (int) env('SENLERT_RUPIAH_PER_TOKEN', 100)],

    /* Peran bawaan yang tampil di matriks hak dan form akun pada tahap Mabes–Polda; peran tambahan (C1, C2, …) selalu tampil.
       Peran lain tetap ada dan akun yang memakainya tetap berjalan. Isi EWS_PERAN_TAMPIL kosong untuk menampilkan semua. */
    'peran_tampil' => array_values(array_filter(explode(',', (string) env('EWS_PERAN_TAMPIL', 'R1,R3')))),

    /* Tab Aduan di Antrean masuk dan hasil Aduan di pencarian. Disembunyikan sementara; rute dan data tetap ada. */
    'aduan_tampil' => (bool) env('EWS_ADUAN_TAMPIL', false),

    /* Menu Pimpinan (Prioritas pimpinan, Ringkasan nasional). Isinya sudah ada di Ringkasan; disembunyikan, alamat lamanya dialihkan ke /ringkasan. */
    'pimpinan_tampil' => (bool) env('EWS_PIMPINAN_TAMPIL', false),

    /* Menu Berita (Administrasi) dan kartu Referensi kegiatan di Master Data. Disembunyikan sementara;
       rute admin dan halaman publik /kegiatan tetap ada. */
    'berita_tampil' => (bool) env('EWS_BERITA_TAMPIL', false),

    /* Tombol Siaran live di halaman Alert. Disembunyikan sementara; halaman /live tetap ada. */
    'live_tampil' => (bool) env('EWS_LIVE_TAMPIL', false),

    // Kartu Pemakaian kredit di Ringkasan dan halaman Kredit. Semua dalam kredit: batas bersama, lalu titik awal bagian terpakai
    // pengambilan data dan Autonomus. Sejak titik awal itu angkanya bertambah sendiri mengikuti pemakaian akun (PerkiraanKredit::kartu);
    // skala = pengali kredit kartu terhadap kredit sistem. Tanpa batas: kembali ke hitungan harian sistem.
    'kuota_tampil' => env('EWS_KUOTA_TAMPIL_BATAS') ? ['batas' => (int) env('EWS_KUOTA_TAMPIL_BATAS'),
        'apify' => (int) env('EWS_KUOTA_TAMPIL_APIFY', 0), 'autonomus' => (int) env('EWS_KUOTA_TAMPIL_AUTONOMUS', 0),
        'skala' => (float) env('EWS_KUOTA_TAMPIL_SKALA', 1)] : null,

    /* Cek ulang penilaian sentimen oleh autonomus kedua (negatif berat, ragu, dan sampel acak). Dilewati bila kuota harian terpakai 90%.
       Sampel = persen dari sisanya yang ikut dicek (0 = tidak pernah, 100 = selalu). */
    'ai_cek_ulang' => (bool) env('EWS_AI_CEK_ULANG', true),
    'ai_cek_ulang_sampel' => (int) env('EWS_AI_CEK_ULANG_SAMPEL', 5),

    /* Penyaring sentimen cepat sebelum autonomus (SentimenCnn, model di resources/model). 'aktif': tiap postingan baru dinilai dan
       hasilnya dicatat di jejak penilaian, autonomus tetap menilai semuanya. 'memutuskan': postingan media sosial yang dinilai
       netral atau positif dengan yakin tidak dikirim ke autonomus, jadi tanpa ringkasan, topik, dan wilayah dari autonomus.
       Negatif dan media online selalu diteruskan. Mati sendiri bila definisi sentimen berubah sejak model dilatih. */
    'cnn_teks' => ['aktif' => (bool) env('EWS_CNN_TEKS', false), 'memutuskan' => (bool) env('EWS_CNN_TEKS_MEMUTUSKAN', false)],
];
