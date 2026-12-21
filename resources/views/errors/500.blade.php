@include('errors._kartu', [
    'kode' => '500',
    'label' => 'Gangguan sistem',
    'judul' => 'Sistem sedang bermasalah',
    'pesan' => 'Permintaan Anda belum bisa dijalankan. Coba lagi sebentar lagi. Kalau terus terjadi, hubungi admin.',
    'aksi' => [
        ['Kembali ke beranda', '/', 'btn btn-primary btn-sm'],
    ],
])
