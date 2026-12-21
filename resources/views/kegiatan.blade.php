<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $berita->judul }} — SAS</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/token-dasar.css?v={{ filemtime(public_path('assets/css/token-dasar.css')) }}">
<link rel="stylesheet" href="/assets/css/tokens.css?v={{ filemtime(public_path('assets/css/tokens.css')) }}">
<link rel="stylesheet" href="/assets/css/landing.css?v={{ filemtime(public_path('assets/css/landing.css')) }}">
<link rel="stylesheet" href="/assets/css/u-umum.css?v={{ filemtime(public_path('assets/css/u-umum.css')) }}">
<link rel="icon" type="image/png" href="/assets/img/logo-emblem.png?v={{ filemtime(public_path('assets/img/logo-emblem.png')) }}">
</head>
<body class="public-site">
<header class="site-header">
  <div class="container">
    <a href="/" class="brand">
      <img class="brand-logo" src="/assets/img/logo-emblem.png?v={{ filemtime(public_path('assets/img/logo-emblem.png')) }}" alt="SAS">
      <div><div class="brand-word">SAS</div></div>
    </a>
    <div class="header-cta"><a href="/masuk" class="btn btn-ghost btn-sm">Masuk ke SAS</a></div>
  </div>
</header>

<main class="section">
  <div class="container um-u-max-860">
    <span class="eyebrow">Dokumentasi Kegiatan</span>
    <h1 class="um-u-mt-8">{{ $berita->judul }}</h1>
    <p class="sub">{{ $berita->ringkasan }}@if ($berita->tanggal) · {{ $berita->tanggal->translatedFormat('d M Y') }}@endif @if ($berita->sumber) · Sumber: {{ $berita->sumber }}@endif</p>

    <figure class="um-u-figur">
      <img src="{{ route('berita.foto', $berita->id) }}" alt="{{ $berita->judul }}" class="um-u-foto">
    </figure>

    @if ($berita->isi)
      @foreach (preg_split('/\n\s*\n/', trim($berita->isi)) as $paragraf)
        <p class="um-u-paragraf">{{ $paragraf }}</p>
      @endforeach
    @else
      <p class="sub">Teks berita untuk kegiatan ini belum diisi.</p>
    @endif
  </div>
</main>
</body>
</html>
