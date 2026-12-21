<!doctype html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
{{-- Ponsel dengan "Situs desktop" menyala: UA-nya desktop tapi layar sentuh sempit, jadi tampilkan selebar desktop. --}}
<script>
(function () {
  var ua = navigator.userAgent, sisiPendek = Math.min(screen.width, screen.height);
  if (navigator.maxTouchPoints > 0 && sisiPendek < 600 && !/Mobi|Android|iPhone/.test(ua)) {
    document.querySelector('meta[name="viewport"]').setAttribute('content', 'width=1280');
  }
})();
</script>
<title>@yield('judul') — Polisi</title>
{{-- Gaya C: halaman menandai @section('gaya-c', '1') (opsional @section('kembali', url)); topbar gelap diganti partials.kepala-c. --}}
@php $gayaC = View::hasSection('gaya-c'); @endphp
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800{{ $gayaC ? '&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700;9..40,800;9..40,900' : '' }}&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/token-dasar.css?v={{ filemtime(public_path('assets/css/token-dasar.css')) }}">
<link rel="stylesheet" href="/assets/css/tokens.css?v={{ filemtime(public_path('assets/css/tokens.css')) }}">
<link rel="stylesheet" href="/assets/css/dashboard.css?v={{ filemtime(public_path('assets/css/dashboard.css')) }}">
<link rel="stylesheet" href="/assets/css/theme-shared.css?v={{ filemtime(public_path('assets/css/theme-shared.css')) }}">
<link rel="stylesheet" href="/assets/css/mobile.css?v={{ filemtime(public_path('assets/css/mobile.css')) }}">
<link rel="icon" type="image/svg+xml" href="/assets/img/polisi-mark.svg">
    @stack('kepala')
<link rel="stylesheet" href="/assets/css/form.css?v={{ filemtime(public_path('assets/css/form.css')) }}">
@if ($gayaC)
<link rel="stylesheet" href="/assets/css/gaya-c.css?v={{ filemtime(public_path('assets/css/gaya-c.css')) }}">
@endif
<link rel="stylesheet" href="/assets/css/polisi-shell.css?v={{ filemtime(public_path('assets/css/polisi-shell.css')) }}">
    @stack('kepala-akhir')
</head>
<body class="app-body{{ request()->is('tiket*') ? ' page-tiket' : '' }}">
<a href="#konten" class="lewati-konten">Lewati ke konten utama</a>
<div class="app-shell">
  @include('partials.sidebar')

  <div class="app-main">
    @unless ($gayaC)
    <header class="app-topbar">
      @include('partials.topbar-tools')
      @php
        $judulHalaman = $__env->yieldContent('judul');
        $bagianHalaman = \App\Support\Menu::bagian();
        $segmen = request()->segments();
        $kembaliUrl = match (true) {
            ($segmen[0] ?? '') === 'platform' && count($segmen) > 2 => '/platform/'.$segmen[1].(isset($rentang) ? '?rentang='.$rentang : ''),
            ($segmen[0] ?? '') === 'tiket' && count($segmen) > 1 => '/tiket',
            ($segmen[0] ?? '') === 'dasbor' && ($segmen[1] ?? '') === 'kapolri' && count($segmen) > 2 => '/dasbor/kapolri',
            ($segmen[0] ?? '') === 'hoaks' && count($segmen) > 1 => '/hoaks',
            ($segmen[0] ?? '') === 'peta' && count($segmen) > 1 => '/peta',
            ($segmen[0] ?? '') === 'admin' && ($segmen[1] ?? '') === 'berita' && count($segmen) > 2 => '/admin/berita',
            ($segmen[0] ?? '') === 'admin' && ($segmen[1] ?? '') === 'konfigurasi' && count($segmen) > 2 => '/admin/konfigurasi',
            ($segmen[0] ?? '') === 'admin' && ($segmen[1] ?? '') === 'hak-akses' && ($segmen[2] ?? '') === 'akun' => '/admin/akun',
            default => '/topik',
        };
      @endphp
      <div class="topbar-page">
        <div class="topbar-page-meta">
          <a href="{{ $kembaliUrl }}" class="topbar-back" onclick="if(document.referrer && document.referrer.startsWith(location.origin + '/') && document.referrer !== location.href && history.length > 1){event.preventDefault();history.back();}">← Kembali</a>
          <div class="topbar-crumb">{{ $bagianHalaman }} / {{ $judulHalaman }}</div>
        </div>
        <h1>
          @hasSection('judul-mobile')
            <span class="desktop-page-title">@yield('judul')</span><span class="mobile-page-title" hidden>@yield('judul-mobile')</span>
          @else
            @yield('judul')
          @endif
        </h1>
        @yield('mobile-summary')
        <div class="sub">@yield('sub')</div>
        @if ($petunjukHalaman = (trim($__env->yieldContent('petunjuk')) ?: \App\Support\Menu::petunjuk()))
          <p class="page-hint" role="note"><strong>Petunjuk:</strong> {{ $petunjukHalaman }}</p>
        @endif
      </div>
    </header>
    @endunless
    <main class="app-content{{ $gayaC ? ' fd' : '' }}" id="konten" tabindex="-1">
      {{-- @section('x', $nilai) menyimpan nilai yang sudah di-escape; dikembalikan mentah agar kepala-c meng-escape sekali saja. --}}
      @if ($gayaC)@include('partials.kepala-c', ['judul' => htmlspecialchars_decode($__env->yieldContent('judul'), ENT_QUOTES), 'kembali' => htmlspecialchars_decode(trim($__env->yieldContent('kembali')), ENT_QUOTES) ?: null, 'petunjuk' => htmlspecialchars_decode(trim($__env->yieldContent('petunjuk')), ENT_QUOTES) ?: null])@endif
      @include('partials.tab-halaman')
      @if (session('galat'))
        <div class="callout bad" role="alert">{{ session('galat') }}</div>
      @endif
      @if (session('status'))
        <div class="callout good" role="status">{{ session('status') }}</div>
      @endif
      {{-- Halaman yang menampilkan galat validasinya sendiri menandai @section('galat-lokal', '1'). --}}
      @if ($errors->any() && ! View::hasSection('galat-lokal'))
        <div class="callout bad" role="alert">
          <strong>Aksi belum tersimpan.</strong>
          @foreach (array_unique($errors->all()) as $pesan)<div>{{ $pesan }}</div>@endforeach
        </div>
      @endif
      @yield('isi')
      @include('partials.cara-baca')
    </main>
    @include('partials.app-footer')
  </div>
</div>
@include('partials.mobile-nav')
<script src="/assets/js/notifikasi-badge.js?v={{ filemtime(public_path('assets/js/notifikasi-badge.js')) }}" defer></script>
<script src="/assets/js/pilih-cari.js?v={{ filemtime(public_path('assets/js/pilih-cari.js')) }}" defer></script>
    <script src="/assets/js/lipat-ponsel.js?v={{ filemtime(public_path('assets/js/lipat-ponsel.js')) }}" defer></script>
<script src="/assets/js/ganti-isi.js?v={{ filemtime(public_path('assets/js/ganti-isi.js')) }}" defer></script>
    @stack('skrip')
    @include('partials.rail-menempel')
</body>
</html>
