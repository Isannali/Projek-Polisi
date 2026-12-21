<?php

/*
 * Kolom "Langkah Rekomendasi" di Laporan Harian: dua sampai tiga langkah formal per aduan, tanpa nama satuan pelaksana.
 * Urutan pencarian: jenis kasus dari uraian tiket (pola pertama yang cocok menang, jadi pola yang lebih khusus ditaruh di atas),
 * lalu kategori data (kode di config/kategori.php), lalu langkah umum. Kata kunci berlaku nasional, bukan istilah satu daerah.
 * Ubah isinya di sini tanpa mengubah kode.
 *
 * Isian langkah (10 Des 2026), diganti di App\Services\Laporan\LaporanAduan supaya dua aduan sejenis tetap terbaca berbeda:
 *   {inti}      inti aduan dari uraian tiket dalam tanda kutip, atau "isu tersebut" bila uraian kosong
 *   {di_lokasi} " di <tempat>" dari lokasi yang disebut konten, atau kosong bila tidak ada
 *   {kanal}     "akun resmi Polri di <platform>" untuk media sosial, atau "rilis resmi kepada media" untuk berita online
 * Kerangka langkah tetap sama untuk semua jenis: respons segera, penyelesaian, lalu mitigasi dan komunikasi.
 */

// Respon awal yang dipakai lebih dari satu jenis kasus atau kategori.
$laporResmi = '{polda} memberi komentar di {unggahan} untuk menanyakan lokasi dan waktu kejadian, serta mengajak korban membuat laporan resmi ke kantor polisi terdekat.';
$narkoba = '{polda} memberi komentar di {unggahan} untuk berterima kasih atas informasinya dan mengajak warga mengirim keterangan lanjutan melalui pesan pribadi.';
$propam = '{polda} memberi komentar di {unggahan} untuk menyampaikan bahwa laporan diterima dan akan diperiksa Propam, serta meminta bukti lanjutan melalui pesan pribadi.';
$bencana = '{polda} memberi komentar di {unggahan} untuk memastikan lokasi terdampak dan menyampaikan layanan darurat 110 bagi warga yang membutuhkan pertolongan.';

return [
    'kasus' => [
        'makar' => [
            'pola' => '/makar|kudeta|separatis|pemberontak|penggulingan/u',
            'langkah' => [
                'Petakan aktor, jaringan, dan penyebar narasi {inti} bersama fungsi intelijen.',
                'Kaji unsur pidana dan koordinasikan langkah hukum bila ditemukan pelanggaran.',
                'Sampaikan penjelasan resmi yang tenang dan berbasis fakta melalui {kanal} untuk meluruskan narasi yang beredar.',
            ],
        ],
        'kerusuhan' => [
            'pola' => '/rusuh|ricuh|bentrok|amuk massa|anarkis|penjarahan/u',
            'langkah' => [
                'Kerahkan personel pengendalian massa untuk meredam situasi dan mengamankan objek vital di lokasi.',
                'Lakukan pendekatan kepada tokoh agama, tokoh adat, dan tokoh masyarakat guna mencegah aksi lanjutan.',
                'Telusuri provokator dan penyebar informasi pemicu, lalu proses sesuai ketentuan hukum.',
            ],
        ],
        'tawuran' => [
            'pola' => '/tawuran|geng motor|gangster|perang sarung/u',
            'langkah' => [
                'Bubarkan kelompok, amankan pelaku, dan sita senjata tajam yang dibawa.',
                'Tingkatkan patroli di titik dan jam rawan yang disebut dalam unggahan.',
                'Libatkan orang tua, sekolah, dan tokoh pemuda dalam pembinaan pelaku di bawah umur.',
            ],
        ],
        'sengketa_lahan' => [
            'pola' => '/\bhgu\b|hak guna usaha|sengketa (lahan|tanah)|konflik agraria|penggusuran|tanah adat|tanah ulayat|perampasan lahan|mafia tanah/u',
            'langkah' => [
                'Petakan para pihak terkait {inti} serta potensi pengerahan massa{di_lokasi}.',
                'Fasilitasi mediasi bersama pemerintah daerah, kantor pertanahan, dan instansi terkait.',
                'Kawal penyampaian aspirasi agar tertib, dan proses dugaan pidana sesuai ketentuan hukum.',
            ],
        ],
        'unjuk_rasa' => [
            'pola' => '/unjuk rasa|\bdemo\b|demonstrasi|aksi massa|long march|mogok kerja/u',
            'langkah' => [
                'Jalin komunikasi dengan koordinator aksi terkait {inti} dan siapkan pengamanan yang humanis{di_lokasi}.',
                'Tetapkan rute, titik kumpul, dan pengaturan lalu lintas di sekitar lokasi aksi.',
                'Sampaikan imbauan resmi melalui {kanal} sebelum dan sesudah aksi agar berjalan tertib.',
            ],
        ],
        'begal' => [
            'pola' => '/begal|rampok|perampasan|jambret|penodongan|ditodong/u',
            'langkah' => [
                'Olah tempat kejadian perkara, kumpulkan rekaman CCTV, dan identifikasi pelaku.',
                'Lakukan pengejaran dan penangkapan, lalu kembangkan ke jaringan pelaku dan penadah.',
                'Tingkatkan patroli di lokasi dan jam rawan serta imbau masyarakat untuk waspada.',
            ],
        ],
        'pembunuhan' => [
            'pola' => '/pembunuhan|dibunuh|membunuh|mayat|jasad/u',
            'langkah' => [
                'Amankan dan olah tempat kejadian perkara serta kumpulkan alat bukti secara ilmiah.',
                'Identifikasi dan tangkap pelaku, lalu proses sesuai ketentuan hukum yang berlaku.',
                'Sampaikan perkembangan penanganan kepada keluarga korban dan publik secara resmi.',
            ],
        ],
        'kekerasan_anak_perempuan' => [
            'pola' => '/bully|perundungan|kdrt|kekerasan dalam rumah tangga|pelecehan|pencabulan|cabul|perkosa|disekap|penculikan|diculik/u',
            'langkah' => [
                'Lindungi dan dampingi korban, termasuk pemeriksaan medis dan visum.',
                'Periksa saksi dan amankan pelaku sesuai ketentuan hukum, dengan perlakuan khusus bila pelaku masih anak.',
                'Jaga kerahasiaan identitas korban dalam setiap penyampaian informasi kepada publik.',
            ],
        ],
        'penganiayaan' => [
            'pola' => '/aniaya|keroyok|dihajar|dipukul|ditikam|dibacok|ditusuk/u',
            'langkah' => [
                'Terima laporan korban dan pastikan korban mendapat visum.',
                'Periksa saksi, kumpulkan barang bukti, dan amankan pelaku.',
                'Cegah aksi balasan melalui koordinasi dengan keluarga dan tokoh setempat.',
            ],
        ],
        'pencurian' => [
            'pola' => '/pencurian|mencuri|dicuri|kecurian|curanmor|\bcurat\b|maling|pembobolan|dibobol/u',
            'langkah' => [
                'Terima laporan korban, olah tempat kejadian perkara, dan kumpulkan rekaman CCTV.',
                'Identifikasi dan tangkap pelaku, kemudian kembangkan ke jaringan pelaku dan penadah.',
                'Kembalikan barang bukti milik korban yang sah tanpa dipungut biaya.',
            ],
        ],
        'penipuan_judi' => [
            'pola' => '/penipuan|ditipu|investasi bodong|judi|judol|pinjol ilegal/u',
            'langkah' => [
                'Terima laporan korban dan kumpulkan bukti transaksi serta komunikasi dengan pelaku.',
                'Telusuri rekening dan akun pelaku, lalu ajukan pemblokiran kepada pihak terkait.',
                'Imbau masyarakat melalui kanal resmi agar waspada terhadap modus serupa.',
            ],
        ],
        'narkoba' => [
            'pola' => '/narkoba|narkotika|\bsabu\b|ganja|ekstasi|tembakau sintetis|miras|minuman keras|oplosan/u',
            'langkah' => [
                'Verifikasi informasi dan lakukan penyelidikan terhadap lokasi serta orang yang disebut.',
                'Lakukan penindakan dan kembangkan ke jaringan pengedar.',
                'Lindungi identitas warga yang memberikan informasi.',
            ],
        ],
        'pelanggaran_anggota' => [
            'pola' => '/pungli|pungutan liar|oknum|suap|pemerasan/u',
            'langkah' => [
                'Lakukan pemeriksaan internal terhadap anggota yang terlibat secara cepat dan transparan.',
                'Amankan bukti dari unggahan dan mintai keterangan pelapor serta saksi.',
                'Sampaikan hasil pemeriksaan dan sanksi yang dijatuhkan secara terbuka kepada publik.',
            ],
        ],
        'ujaran_kebencian' => [
            'pola' => '/ujaran kebencian|\bsara\b|penistaan|penodaan agama|rasis|intoleran/u',
            'langkah' => [
                'Amankan bukti digital terkait {inti} dan identifikasi akun penyebarnya.',
                'Lakukan patroli siber dan ajukan penurunan konten yang melanggar ketentuan.',
                'Libatkan tokoh agama dan tokoh masyarakat untuk meredam ketegangan{di_lokasi}.',
            ],
        ],
        'hoaks' => [
            'pola' => '/hoaks|hoax|berita bohong|disinformasi|provokasi/u',
            'langkah' => [
                'Verifikasi kebenaran informasi dan sampaikan klarifikasi resmi melalui kanal Polri.',
                'Telusuri akun penyebar pertama dan lakukan penegakan hukum bila memenuhi unsur pidana.',
                'Ajukan penurunan konten kepada platform terkait.',
            ],
        ],
        'kecelakaan' => [
            'pola' => '/kecelakaan|tabrak|\blaka\b|terguling/u',
            'langkah' => [
                'Lakukan olah tempat kejadian perkara kecelakaan dan evakuasi korban ke fasilitas kesehatan.',
                'Atur arus lalu lintas di sekitar lokasi untuk mencegah kecelakaan susulan.',
                'Periksa pengemudi dan kendaraan, lalu proses sesuai ketentuan hukum.',
            ],
        ],
        'bencana' => [
            'pola' => '/bencana|banjir|longsor|gempa|tsunami|erupsi|puting beliung|angin kencang|banjir bandang/u',
            'langkah' => [
                'Kerahkan personel untuk evakuasi dan pertolongan korban bersama BPBD dan instansi terkait.',
                'Amankan lokasi terdampak serta harta benda warga yang ditinggalkan.',
                'Sampaikan informasi resmi mengenai jalur aman dan lokasi posko pengungsian.',
            ],
        ],
        'kebakaran' => [
            'pola' => '/kebakaran|terbakar|dibakar/u',
            'langkah' => [
                'Amankan lokasi dan bantu pemadaman bersama dinas pemadam kebakaran.',
                'Lakukan olah tempat kejadian perkara untuk memastikan penyebab kebakaran.',
                'Data korban dan kerugian, lalu sampaikan perkembangan secara resmi.',
            ],
        ],
        'kritik_kinerja' => [
            'pola' => '/kinerja (polri|polisi|kepolisian)|reformasi polri|(copot|mundur|evaluasi|pecat) (kapolri|kapolda|kapolres|kapolsek)|polisi tidak becus|polri gagal/u',
            'langkah' => [
                'Siapkan penjelasan resmi atas sorotan {inti} yang berbasis data dan capaian yang dapat diperiksa.',
                'Sampaikan tanggapan melalui {kanal} tanpa bersikap defensif.',
                'Pantau perkembangan percakapan selama 1x24 jam dan siapkan informasi lanjutan bila sorotan meluas.',
            ],
        ],
    ],

    // Bila uraian tidak cocok dengan jenis kasus mana pun.
    'topik' => [
        'kejahatan_jalanan' => [
            'Olah tempat kejadian perkara dan kumpulkan keterangan saksi serta rekaman CCTV.',
            'Identifikasi dan tangkap pelaku, lalu proses sesuai ketentuan hukum.',
            'Tingkatkan patroli di lokasi dan jam rawan.',
        ],
        'isu_sosial' => [
            'Lindungi korban dan tangani laporan terkait {inti} secara resmi dan terukur.',
            'Koordinasikan dengan keluarga, sekolah, dan tokoh setempat untuk mencegah aksi balasan.',
        ],
        'lalu_lintas' => [
            'Cek lokasi dan atur arus lalu lintas secara langsung.',
            'Tindak pelanggaran yang terekam dan sampaikan informasi terbaru melalui kanal resmi.',
        ],
        'narkoba_miras' => [
            'Verifikasi informasi dan lakukan penyelidikan terhadap lokasi yang disebut.',
            'Lakukan penindakan dan kembangkan ke jaringan pengedar.',
        ],
        'pelanggaran_personel' => [
            'Lakukan pemeriksaan internal terhadap anggota yang terlibat secara transparan.',
            'Sampaikan hasil pemeriksaan dan sanksi secara terbuka kepada publik.',
        ],
        'pelayanan_publik' => [
            'Hubungi pelapor, selesaikan keluhan, dan perbaiki layanan yang dikeluhkan.',
            'Sampaikan tanggapan resmi beserta hasil perbaikannya.',
        ],
        'kinerja_kelembagaan' => [
            'Siapkan penjelasan resmi terkait {inti} yang berbasis data dan capaian yang dapat diperiksa.',
            'Sampaikan tanggapan melalui {kanal} tanpa bersikap defensif.',
        ],
        'apresiasi_masyarakat' => [
            'Sampaikan terima kasih dan bagikan ulang apresiasi melalui kanal resmi.',
            'Berikan penghargaan kepada anggota yang diapresiasi.',
        ],
        'bencana_darurat' => [
            'Kerahkan personel untuk evakuasi dan pertolongan korban bersama instansi terkait.',
            'Amankan lokasi terdampak dan sampaikan informasi resmi kepada masyarakat.',
        ],
        'ekonomi_ketenagakerjaan' => [
            'Jalin komunikasi dengan para pihak terkait {inti} dan petakan potensi aksi massa{di_lokasi}.',
            'Kawal penyampaian pendapat agar berjalan tertib dan aman.',
        ],
        'lingkungan_infrastruktur' => [
            'Cek lokasi{di_lokasi} dan verifikasi dugaan pelanggaran terkait {inti} bersama instansi terkait.',
            'Lakukan penegakan hukum bila ditemukan unsur pidana.',
        ],
        'kegiatan_event' => [
            'Pastikan izin keramaian dan petakan titik rawan di lokasi kegiatan.',
            'Amankan jalannya kegiatan serta atur arus lalu lintas di sekitarnya.',
        ],
    ],

    'umum' => [
        'Verifikasi kebenaran informasi dan lokasi kejadian secara langsung.',
        'Lakukan langkah kepolisian secara resmi dan terukur sesuai hasil verifikasi.',
    ],

    // Catatan penutup rekomendasi, permintaan klien (10 Des 2026). Tampil sekali di bawah tabel laporan harian, bukan di tiap baris.
    'penutup' => 'Setelah penanganan kepolisian atas kejadian tersebut dipublikasikan, segera unggah publikasinya ke dalam sistem SAS agar mendapat poin responsivitas penanganan terbaik.',

    /*
     * Butir pertama kolom Langkah Rekomendasi: respon awal Polda tujuan di unggahan sumber, dicari dengan kunci yang sama
     * (jenis kasus, lalu kategori data, lalu umum). {polda} = nama satuan tujuan tiket, {unggahan} = akun dan platform postingan.
     */
    'respon' => [
        'makar' => '{polda} memberi komentar di {unggahan} untuk meluruskan informasi dengan fakta resmi dan mengimbau warga tidak menyebarkan narasi yang belum terverifikasi.',
        'sengketa_lahan' => '{polda} memberi komentar di {unggahan} untuk menyampaikan bahwa Polri mengawal penyelesaian secara adil dan mengajak para pihak menempuh jalur dialog serta hukum.',
        'unjuk_rasa' => '{polda} memberi komentar di {unggahan} untuk menyampaikan bahwa Polri menghormati penyampaian pendapat dan siap mengawal agar berjalan tertib dan aman.',
        'ujaran_kebencian' => '{polda} memberi komentar di {unggahan} untuk mengimbau warga menjaga kerukunan dan tidak ikut menyebarkan konten yang memecah belah.',
        'kritik_kinerja' => '{polda} memberi komentar di {unggahan} untuk berterima kasih atas kritiknya dan menyampaikan bahwa masukan tersebut menjadi bahan evaluasi.',
        'kerusuhan' => '{polda} memberi komentar di {unggahan} berisi imbauan agar warga tetap tenang, tidak terpancing, dan hanya mempercayai informasi resmi Polri.',
        'tawuran' => '{polda} memberi komentar di {unggahan} untuk menanyakan lokasi dan waktu kejadian, serta menyampaikan bahwa laporan diteruskan ke petugas setempat.',
        'begal' => $laporResmi,
        'pembunuhan' => '{polda} memberi komentar di {unggahan} untuk mengklarifikasi kebenaran kejadian dan menyampaikan bahwa perkembangan penanganan akan diumumkan melalui kanal resmi Polri.',
        'kekerasan_anak_perempuan' => '{polda} memberi komentar di {unggahan} yang mengajak korban atau keluarga menghubungi Polri melalui pesan pribadi atau layanan 110, tanpa menyebut identitas korban.',
        'penganiayaan' => '{polda} memberi komentar di {unggahan} untuk mengklarifikasi kejadian dan mengajak korban membuat laporan resmi serta menjalani visum.',
        'pencurian' => $laporResmi,
        'penipuan_judi' => '{polda} memberi komentar di {unggahan} yang mengajak korban melapor dengan membawa bukti transaksi, serta mengimbau warga agar tidak mengirim uang kepada pelaku.',
        'narkoba' => $narkoba,
        'pelanggaran_anggota' => $propam,
        'hoaks' => '{polda} memberi komentar di {unggahan} untuk mengklarifikasi kebenaran informasi tersebut dan mengarahkan warga ke penjelasan resmi Polri.',
        'kecelakaan' => '{polda} memberi komentar di {unggahan} untuk mengklarifikasi kebenaran kejadian serta menanyakan lokasi persis dan kondisi korban.',
        'bencana' => $bencana,
        'kebakaran' => '{polda} memberi komentar di {unggahan} untuk memastikan lokasi kejadian dan menanyakan ada tidaknya korban.',

        'kejahatan_jalanan' => $laporResmi,
        'isu_sosial' => '{polda} memberi komentar di {unggahan} untuk mengklarifikasi kejadian dan mengajak pihak yang dirugikan melapor secara resmi.',
        'lalu_lintas' => '{polda} memberi komentar di {unggahan} untuk menanyakan lokasi persis dan menyampaikan bahwa laporan diteruskan ke petugas lalu lintas setempat.',
        'narkoba_miras' => $narkoba,
        'pelanggaran_personel' => $propam,
        'pelayanan_publik' => '{polda} memberi komentar di {unggahan} berisi permohonan maaf atas ketidaknyamanan dan meminta rincian keluhan melalui pesan pribadi.',
        'kinerja_kelembagaan' => '{polda} memberi komentar di {unggahan} untuk berterima kasih atas masukannya dan menyampaikan penjelasan singkat yang berbasis data.',
        'apresiasi_masyarakat' => '{polda} memberi komentar di {unggahan} berisi ucapan terima kasih atas dukungan masyarakat.',
        'bencana_darurat' => $bencana,
        'ekonomi_ketenagakerjaan' => '{polda} memberi komentar di {unggahan} untuk menyampaikan bahwa Polri siap mengawal penyampaian pendapat agar berjalan tertib dan aman.',
        'lingkungan_infrastruktur' => '{polda} memberi komentar di {unggahan} untuk menanyakan lokasi persis dan menyampaikan bahwa laporan diteruskan ke instansi terkait.',
        'kegiatan_event' => '{polda} memberi komentar di {unggahan} berisi informasi pengamanan dan pengaturan lalu lintas di sekitar lokasi kegiatan.',

        'umum' => '{polda} memberi komentar di {unggahan} untuk mengklarifikasi kebenaran kejadian tersebut.',
    ],
];
