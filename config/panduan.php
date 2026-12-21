<?php

/*
 * Panduan langkah penanganan per kategori data (kode di config/kategori.php), untuk halaman
 * "Langkah penanganan per satuan" di Laporan Harian. Tiap langkah ditulis "Fungsi: tindakan".
 * polda = Polda tujuan tiket, polres = Polres/Polsek penerima link, mabes = satker Mabes (hanya
 * di laporan nasional, untuk kasus Kritis atau Tinggi yang belum selesai).
 * Usulan awal: belum disetujui Mabes. Ubah isinya di sini tanpa mengubah kode.
 */
return [
    'topik' => [
        'kejahatan_jalanan' => [
            'polda' => [
                'Ditreskrimum: dukung Polres mengungkap pelaku, terutama bila pelaku beraksi di lebih dari satu wilayah.',
                'Bidhumas: sampaikan perkembangan pengungkapan di kanal resmi setelah ada hasil.',
            ],
            'polres' => [
                'Satreskrim: olah TKP, kumpulkan rekaman CCTV atau video unggahan, dan identifikasi pelaku.',
                'Satsamapta: tingkatkan patroli di lokasi dan jam rawan yang disebut dalam unggahan.',
                'Bhabinkamtibmas: temui korban dan warga sekitar, lalu arahkan korban membuat laporan polisi.',
                'Satbinmas: untuk tawuran atau geng motor, undang orang tua dan tokoh pemuda untuk pembinaan.',
            ],
            'mabes' => ['Bareskrim: pantau bila kasus menonjol atau pelaku beraksi lintas Polda.'],
        ],
        'isu_sosial' => [
            'polda' => [
                'Ditres PPA & PPO: dampingi penanganan bila korban anak atau perempuan.',
                'Ditreskrimum: supervisi penyidikan penganiayaan.',
                'Bidhumas: sampaikan perkembangan tanpa membuka identitas korban dan pelaku anak.',
                'Ditintelkam dan Ditressiber: untuk kerusuhan, bentrok antarkelompok, atau hoaks pemicunya, petakan pihak yang terlibat dan telusuri penyebar hoaks.',
            ],
            'polres' => [
                'Satreskrim (Unit PPA): terima laporan, lakukan visum, dan periksa saksi.',
                'Bhabinkamtibmas: koordinasi dengan sekolah, keluarga, dan tokoh setempat untuk mencegah aksi balasan.',
                'Sihumas: imbau warganet tidak menyebarkan ulang video yang menampilkan korban.',
                'Satsamapta dan Bhabinkamtibmas: untuk kerusuhan atau bentrok, amankan lokasi dan cegah aksi balasan bersama tokoh agama dan tokoh adat.',
            ],
            'mabes' => ['Bareskrim (Dittipid PPA & PPO): pantau bila kasus menjadi perhatian nasional.'],
        ],
        'lalu_lintas' => [
            'polda' => [
                'Ditlantas: periksa kejadian atau keluhan dan arahkan Satlantas di lokasi.',
                'Bidhumas: sampaikan informasi pengalihan arus atau klarifikasi di kanal resmi.',
            ],
            'polres' => [
                'Satlantas: cek lokasi, atur arus, dan tangani kecelakaan atau pelanggaran yang terekam.',
                'Sihumas: tanggapi unggahan dengan informasi terbaru dari lapangan.',
            ],
            'mabes' => ['Korlantas: pantau bila menyangkut jalan nasional atau arus mudik.'],
        ],
        'narkoba_miras' => [
            'polda' => [
                'Ditresnarkoba: verifikasi informasi dan lakukan penyelidikan.',
            ],
            'polres' => [
                'Satresnarkoba: selidiki lokasi dan orang yang disebut dalam unggahan.',
                'Satsamapta: razia peredaran miras di lokasi yang disebut.',
                'Bhabinkamtibmas: kumpulkan informasi warga tanpa membuka identitas pelapor.',
            ],
            'mabes' => ['Bareskrim (Dittipidnarkoba): pantau bila terindikasi jaringan lintas Polda.'],
        ],
        'pelanggaran_personel' => [
            'polda' => [
                'Bidpropam: klarifikasi dan periksa anggota yang terlibat.',
                'Bidhumas: sampaikan klarifikasi resmi setelah fakta awal terkonfirmasi.',
            ],
            'polres' => [
                'Sipropam: identifikasi anggota dari unggahan, amankan bukti, dan laporkan ke Bidpropam.',
                'Kapolres: pastikan pemeriksaan berjalan, awasi langsung layanan yang dikeluhkan (pungli di pos, SIM, SKCK), dan sampaikan hasilnya ke Polda.',
            ],
            'mabes' => ['Divpropam: supervisi pemeriksaan bila kasus kritis atau viral nasional.'],
        ],
        'pelayanan_publik' => [
            'polda' => [
                'Fungsi pelayanan terkait (SPKT, Ditlantas untuk SIM, Ditintelkam untuk SKCK): cek keluhan dan perbaiki layanannya.',
            ],
            'polres' => [
                'SPKT atau fungsi yang dikeluhkan: hubungi pengunggah, selesaikan keluhannya, dan catat hasilnya.',
                'Sihumas: sampaikan tanggapan di kanal resmi.',
            ],
            'mabes' => [],
        ],
        'kinerja_kelembagaan' => [
            'polda' => [
                'Bidhumas: siapkan penjelasan berbasis data dan capaian yang bisa diperiksa.',
                'Itwasda: catat kritik yang menyangkut kinerja satuan sebagai bahan evaluasi.',
            ],
            'polres' => [
                'Sihumas: tanggapi di kanal resmi dengan data, tanpa berdebat dengan pengunggah.',
            ],
            'mabes' => ['Divhumas: pantau narasi bila menyebar ke banyak wilayah.'],
        ],
        'apresiasi_masyarakat' => [
            'polda' => [
                'Bidhumas: bagikan ulang di kanal resmi dan sampaikan terima kasih.',
            ],
            'polres' => [
                'Kapolres: beri penghargaan kepada anggota yang diapresiasi.',
                'Sihumas: tanggapi dan bagikan ulang unggahan.',
            ],
            'mabes' => [],
        ],
        'bencana_darurat' => [
            'polda' => [
                'Ditsamapta: kerahkan personel untuk evakuasi dan pengamanan lokasi bencana bersama BPBD.',
                'Bidhumas: sampaikan informasi posko, jalur evakuasi, dan luruskan hoaks bencana.',
            ],
            'polres' => [
                'Satsamapta: bantu evakuasi warga dan amankan lokasi terdampak.',
                'Satlantas: atur arus di jalan yang terdampak atau ditutup.',
                'Bhabinkamtibmas: data warga terdampak dan sampaikan kebutuhan ke posko.',
            ],
            'mabes' => ['Korbrimob dan Divhumas: pantau bila bencana berskala besar atau lintas Polda.'],
        ],
        'ekonomi_ketenagakerjaan' => [
            'polda' => [
                'Ditintelkam: petakan rencana aksi buruh atau sengketa industrial, jumlah massa, waktu, dan lokasinya.',
                'Ditsamapta: siapkan pengamanan sesuai hasil pemetaan.',
            ],
            'polres' => [
                'Satintelkam: jalin komunikasi dengan serikat pekerja, perusahaan, dan Disnaker setempat.',
                'Satsamapta: amankan aksi dan objek vital yang disebut dalam unggahan.',
            ],
            'mabes' => ['Baintelkam: pantau bila aksi meluas ke wilayah lain.'],
        ],
        'lingkungan_infrastruktur' => [
            'polda' => [
                'Ditreskrimsus (Tipidter): verifikasi dugaan pencemaran, tambang ilegal, atau pelanggaran proyek.',
                'Bidhumas: sampaikan langkah penanganan setelah fakta awal terkonfirmasi.',
            ],
            'polres' => [
                'Satreskrim (Tipidter): cek lokasi, kumpulkan bukti, dan koordinasi dengan dinas lingkungan hidup.',
                'Bhabinkamtibmas: redam ketegangan warga di sekitar lokasi.',
            ],
            'mabes' => ['Bareskrim (Dittipidter): pantau bila menyangkut perusahaan besar atau lintas Polda.'],
        ],
        'kegiatan_event' => [
            'polda' => [
                'Ditintelkam: pastikan izin keramaian dan petakan perkiraan jumlah pengunjung.',
                'Ditsamapta dan Ditlantas: susun rencana pengamanan dan pengaturan arus.',
            ],
            'polres' => [
                'Satsamapta: amankan lokasi kegiatan dan titik rawan desak-desakan.',
                'Satlantas: atur arus dan parkir di sekitar lokasi.',
                'Sihumas: sampaikan informasi pengalihan arus dan imbauan di kanal resmi.',
            ],
            'mabes' => ['Baharkam: pantau bila kegiatan berskala nasional.'],
        ],
    ],

    // Kategori tidak dikenal atau aduan tanpa topik.
    'lainnya' => [
        'polda' => [
            'Fungsi terkait: verifikasi kebenaran unggahan dan lokasi kejadian.',
            'Bidhumas: siapkan tanggapan resmi bila informasi terbukti tidak benar.',
        ],
        'polres' => [
            'Polres wilayah kejadian: cek lapangan dan laporkan hasilnya ke Polda.',
        ],
        'mabes' => ['Divhumas: pantau bila kasus menjadi perhatian nasional.'],
    ],
];
