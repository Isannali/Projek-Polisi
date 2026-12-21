<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $klarifikasi->judul }} · Klarifikasi resmi SAS</title>
<link rel="icon" type="image/png" href="/assets/img/logo-emblem.png?v={{ filemtime(public_path('assets/img/logo-emblem.png')) }}">
  <style>
    body { margin: 0; background: #f2f5fa; color: #0b1f4d; font: 1rem/1.6 system-ui, sans-serif; padding: clamp(1rem, 5vw, 4rem); }
    main { max-width: 44rem; margin: auto; padding: clamp(1.25rem, 4vw, 3rem); background: #fff; border: 1px solid #dce3ee; border-radius: 1rem; }
    h1 { line-height: 1.2; overflow-wrap: anywhere; }
    .fakta { white-space: pre-wrap; overflow-wrap: anywhere; }
    strong { color: #9b1c1c; }
  </style>
</head>
<body>
  <main>
    <p>SAS · Klarifikasi resmi Polri</p>
    <strong>Hoaks</strong>
    <h1>{{ $klarifikasi->judul }}</h1>
    <div class="fakta">{{ $klarifikasi->fakta }}</div>
  </main>
</body>
</html>
