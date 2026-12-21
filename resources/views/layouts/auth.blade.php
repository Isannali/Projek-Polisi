<!doctype html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'Polisi · Akses Petugas')</title>
<link rel="icon" type="image/svg+xml" href="/assets/img/polisi-mark.svg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/token-dasar.css?v={{ filemtime(public_path('assets/css/token-dasar.css')) }}">
<link rel="stylesheet" href="/assets/css/auth-pages.css?v={{ filemtime(public_path('assets/css/auth-pages.css')) }}">
<meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body class="auth-page">
<div class="auth-layout polisi-auth-layout">
  @include('auth._brand-panel')
  <main class="auth-main">
    @yield('auth-content')
  </main>
</div>
</body>
</html>
