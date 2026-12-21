@include('errors._kartu', [
    'kode' => '403',
    'label' => 'Akses dibatasi',
    'judul' => 'Peran Anda tidak boleh membuka halaman ini',
    'pesan' => $exception?->getMessage() ?: 'Peran yang sedang Anda pakai tidak punya izin membuka halaman ini.',
    'aksi' => [
        ['Kembali ke beranda', '/', 'btn btn-primary btn-sm'],
        ['Buka pengaturan', '/pengaturan', 'btn btn-ghost btn-sm'],
    ],
])
