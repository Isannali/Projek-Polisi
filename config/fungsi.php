<?php

/*
 * Pemetaan topik kata kunci ke fungsi Polres (slide alur langkah 5).
 * Usulan awal: belum disetujui Mabes. Topik yang tidak ada di daftar tidak mendapat fungsi otomatis;
 * Piket SPKT menetapkan fungsi secara manual.
 */
return [
    // Pilihan fungsi saat meneruskan tiket ke satuan (form "Teruskan ke satuan"): nama di Polda => nama di Polres/Polsek.
    // Yang disimpan di tiket_disposisi.bagian adalah nama sesuai tingkat penerima (DisposisiService::namaBagian).
    'bagian' => [
        'Ditintelkam' => 'Satintelkam',
        'Ditreskrimum' => 'Satreskrim',
        'Ditreskrimsus' => 'Satreskrim (Tipidter)',
        'Ditresnarkoba' => 'Satresnarkoba',
        'Ditressiber' => 'Satreskrim (Siber)',
        'Ditres PPA & PPO' => 'Satres PPA & PPO',
        'Ditsamapta' => 'Satsamapta',
        'Ditlantas' => 'Satlantas',
        'Ditbinmas' => 'Satbinmas',
        'Ditpamovit' => 'Satpamobvit',
        'Ditpolairud' => 'Satpolairud',
        'Dittahti' => 'Sattahti',
        'Bidpropam' => 'Sipropam',
        'Bidhumas' => 'Sihumas',
    ],
    // Kode fungsi topik => bagian Polda yang menerima disposisi.
    'bagian_fungsi' => [
        'itwasda_propam' => 'Bidpropam', 'ditreskrim_sus_um' => 'Ditreskrimum', 'ditreskrimsus' => 'Ditreskrimsus',
        'intelkam' => 'Ditintelkam', 'ditlantas' => 'Ditlantas', 'ditsamapta' => 'Ditsamapta',
        'ditresnarkoba' => 'Ditresnarkoba', 'bidhumas' => 'Bidhumas',
    ],
    // Perintah cadangan bila saran autonomus belum siap: umum (awal dan akhir), per fungsi, dan untuk hoaks.
    'perintah_umum' => ['Segera cek kebenaran informasi ini ke lapangan.', 'Laporkan hasil cek dan tindakan yang dilakukan lewat link ini.'],
    'perintah' => [
        'itwasda_propam' => ['Identifikasi anggota yang diduga terlibat dan kesatuannya.', 'Bila benar, lakukan pemeriksaan oleh Propam.'],
        'ditreskrim_sus_um' => ['Datangi korban dan lokasi kejadian.', 'Terima laporan dan lakukan penyelidikan.'],
        'ditreskrimsus' => ['Lakukan penyelidikan sesuai kewenangan tindak pidana khusus.'],
        'intelkam' => ['Petakan situasi dan tokoh setempat.', 'Lakukan langkah cegah agar situasi tidak meluas.'],
        'ditlantas' => ['Lakukan patroli atau penindakan di lokasi.'],
        'ditsamapta' => ['Lakukan pengamanan atau patroli di lokasi.'],
        'ditresnarkoba' => ['Lakukan penyelidikan peredaran narkoba di lokasi.'],
        'bidhumas' => ['Siapkan klarifikasi resmi.'],
    ],
    'perintah_hoaks' => [
        'Segera publikasikan klarifikasi resmi di akun resmi satuan.',
        'Kirim tautan publikasi klarifikasi lewat link ini.',
        'Bila disebar dengan sengaja, laporkan akun penyebar ke Ditressiber.',
    ],
    'topik' => [
        'pelanggaran_personel' => 'itwasda_propam',
        'kejahatan_jalanan' => 'ditreskrim_sus_um',
        'isu_sosial' => 'ditreskrim_sus_um',
        'lalu_lintas' => 'ditlantas',
        'narkoba_miras' => 'ditresnarkoba',
        'ekonomi_ketenagakerjaan' => 'intelkam',
        'lingkungan_infrastruktur' => 'ditreskrimsus',
        'kegiatan_event' => 'ditsamapta',
        'bencana_darurat' => 'ditsamapta',
    ],
];
