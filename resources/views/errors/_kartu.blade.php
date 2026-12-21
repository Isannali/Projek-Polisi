<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $label }} — SAS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/token-dasar.css?v={{ filemtime(public_path('assets/css/token-dasar.css')) }}">
<link rel="stylesheet" href="/assets/css/tokens.css?v={{ filemtime(public_path('assets/css/tokens.css')) }}">
<link rel="stylesheet" href="/assets/css/dashboard.css?v={{ filemtime(public_path('assets/css/dashboard.css')) }}">
<link rel="icon" type="image/png" href="/assets/img/logo-emblem.png?v={{ filemtime(public_path('assets/img/logo-emblem.png')) }}">
<style>
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: var(--sp-6); background: var(--c-bg); color: var(--c-ink); font-family: var(--font-ui); }
  .err-card { width: 100%; max-width: 480px; padding: var(--sp-7); border: 1px solid var(--c-line-2); border-radius: var(--r-lg); background: #fff; box-shadow: var(--sh-1); display: flex; flex-direction: column; gap: var(--sp-4); }
  .err-code { display: inline-flex; width: fit-content; padding: var(--sp-1) var(--sp-3); border-radius: var(--r-pill); background: var(--c-kritis-bg); color: var(--c-kritis-tx); font-size: var(--fs-12); font-weight: var(--fw-judul); letter-spacing: .04em; text-transform: uppercase; }
  .err-card h1 { margin: 0; font-size: var(--fs-20); color: var(--c-navy); }
  .err-card p { margin: 0; font-size: var(--fs-14); line-height: var(--lh-isi); color: var(--c-ink-2); }
  .err-actions { display: flex; flex-wrap: wrap; gap: var(--sp-3); margin-top: var(--sp-1); }
  /* Tombol sama dengan tombol utama dan tombol garis di aplikasi (gaya-c.css), bukan gradasi emas dashboard.css. */
  .err-actions a { min-height: var(--h-44); box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center; padding: 0 var(--sp-5); border: 1px solid var(--c-blue); border-radius: var(--r-md); background: var(--c-blue); color: #fff; font: 700 14px/1 'Plus Jakarta Sans', system-ui, sans-serif; text-decoration: none; box-shadow: none; }
  .err-actions a:hover { background: var(--c-blue-hover); border-color: var(--c-blue-hover); }
  .err-actions a.btn-ghost { background: #fff; border-color: var(--c-line); color: var(--c-ink); }
  @media (max-width:480px) { .err-actions a { flex: 1 1 100%; } }
  .err-actions a.btn-ghost:hover { background: var(--c-blue-soft); border-color: var(--c-line); }
</style>
</head>
<body>
  <main class="err-card" role="main">
    <span class="err-code">{{ $kode }} · {{ $label }}</span>
    <h1>{{ $judul }}</h1>
    <p>{{ $pesan }}</p>
    <div class="err-actions">
      @foreach ($aksi as [$teks, $href, $kelas])
        <a class="{{ $kelas }}" href="{{ $href }}">{{ $teks }}</a>
      @endforeach
    </div>
  </main>
</body>
</html>
