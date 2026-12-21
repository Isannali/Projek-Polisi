@php
  // Penerima link penanganan tidak punya akun: arahkan kembali ke halaman link, bukan ke dasbor.
  $segmen = request()->segments();
  $aksi = match (true) {
      auth()->check() => [['Kembali ke beranda', '/', 'btn btn-primary btn-sm']],
      ($segmen[0] ?? null) === 'p' && isset($segmen[1]) => [['Kembali ke halaman link', '/p/'.$segmen[1], 'btn btn-primary btn-sm']],
      default => [['Ke halaman masuk', '/masuk', 'btn btn-primary btn-sm']],
  };
@endphp
@include('errors._kartu', [
    'kode' => '429',
    'label' => 'Terlalu sering',
    'judul' => 'Permintaan terlalu sering',
    'pesan' => 'Tunggu beberapa menit sebelum mencoba lagi.',
    'aksi' => $aksi,
])
