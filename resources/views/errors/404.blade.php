@include('errors._kartu', [
    'kode' => '404',
    'label' => 'Tidak ditemukan',
    'judul' => 'Halaman tidak ditemukan',
    'pesan' => 'Alamat yang Anda buka tidak ada atau sudah dipindahkan.',
    'aksi' => [
        ['Kembali ke beranda', '/', 'btn btn-primary btn-sm'],
    ],
])
