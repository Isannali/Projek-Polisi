<?php

/*
 * Dua belas kategori data (slide "12 Keyword Lanjutan"). Kunci = kode topik pada kata_kunci.topik; jenis menandai sasaran:
 * eksternal (kejadian di masyarakat) atau internal (soal anggota dan layanan Polri).
 * Kode di luar daftar (data lama) tetap tampil lewat App\Support\Kategori.
 * definisi dikirim ke Autonomus bersama kodenya supaya pilihan topik tidak hanya ditebak dari nama kode.
 */
return [
    'topik' => [
        'kinerja_kelembagaan' => ['label' => 'Kinerja kelembagaan', 'jenis' => 'internal', 'definisi' => 'kritik atau penilaian atas kinerja dan kebijakan Polri sebagai lembaga, bukan perilaku satu anggota'],
        'pelayanan_publik' => ['label' => 'Pelayanan publik', 'jenis' => 'internal', 'definisi' => 'keluhan layanan polisi: SPKT, laporan tidak ditindaklanjuti, SIM, SKCK'],
        'kejahatan_jalanan' => ['label' => 'Kejahatan jalanan', 'jenis' => 'eksternal', 'definisi' => 'begal, jambret, curanmor, pencurian, perampokan, penganiayaan, tawuran, geng motor, balap liar, premanisme; bukan kerusuhan massa'],
        'lalu_lintas' => ['label' => 'Lalu lintas', 'jenis' => 'eksternal', 'definisi' => 'kecelakaan, macet, tilang, razia, parkir liar, knalpot brong'],
        'pelanggaran_personel' => ['label' => 'Pelanggaran personel', 'jenis' => 'internal', 'definisi' => 'pungli, kekerasan, arogansi, atau pelanggaran disiplin oleh anggota polisi'],
        'apresiasi_masyarakat' => ['label' => 'Apresiasi masyarakat', 'jenis' => 'internal', 'definisi' => 'terima kasih atau pujian warga atas tindakan polisi'],
        'bencana_darurat' => ['label' => 'Bencana dan darurat', 'jenis' => 'eksternal', 'definisi' => 'banjir, longsor, gempa, karhutla, evakuasi'],
        'isu_sosial' => ['label' => 'Sosial dan kelompok rentan', 'jenis' => 'eksternal', 'definisi' => 'kekerasan terhadap anak, perempuan, atau penyandang disabilitas, perundungan; juga kerusuhan, bentrok antarkelompok, SARA, dan hoaks pemicunya'],
        'ekonomi_ketenagakerjaan' => ['label' => 'Ekonomi dan ketenagakerjaan', 'jenis' => 'eksternal', 'definisi' => 'PHK, upah, sengketa industrial, demo buruh'],
        'lingkungan_infrastruktur' => ['label' => 'Lingkungan dan infrastruktur', 'jenis' => 'eksternal', 'definisi' => 'pencemaran, limbah, tambang, sengketa proyek'],
        'narkoba_miras' => ['label' => 'Narkoba dan miras', 'jenis' => 'eksternal', 'definisi' => 'peredaran atau penyalahgunaan narkoba dan miras'],
        'kegiatan_event' => ['label' => 'Kegiatan dan event publik', 'jenis' => 'eksternal', 'definisi' => 'konser, pertandingan, wisata, keramaian dan pengamanannya'],
    ],
];
