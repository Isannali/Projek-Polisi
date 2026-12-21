@include('errors._kartu', [
    'kode' => '419',
    'label' => 'Waktu masuk habis',
    'judul' => 'Waktu masuk Anda sudah habis',
    'pesan' => 'Demi keamanan, isian Anda belum terkirim. Muat ulang halaman lalu kirim lagi. Kalau diminta, masuk kembali.',
    'aksi' => [
        ['Masuk kembali', '/masuk', 'btn btn-primary btn-sm'],
        ['Kembali ke beranda', '/', 'btn btn-ghost btn-sm'],
    ],
])
