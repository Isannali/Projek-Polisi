<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>E-flyer klarifikasi · {{ $tiket->nomor }}</title>
<link rel="stylesheet" href="/assets/css/u-flyer.css?v={{ filemtime(public_path('assets/css/u-flyer.css')) }}">
</head>
<body class="flyer-halaman">
<div class="flyer-bar">
  <a href="/hoaks/{{ $tiket->id }}">← Kembali</a>
  <a href="/hoaks/{{ $tiket->id }}/flyer.png" download>Unduh PNG</a>
  <button type="button" onclick="window.print()">Cetak / simpan PDF</button>
</div>
<div class="flyer-skala" id="skala">
<article class="flyer" aria-label="E-flyer klarifikasi hoaks">
  <header class="fl-kepala">
    <span class="fl-logo"><img src="/assets/img/logo-polri.png" alt="Lambang Polri"></span>
    <div>
      <div class="fl-instansi">{{ $f['instansi'] }}</div>
      <div class="fl-satuan">{{ $f['satuan'] }}</div>
      <div class="fl-sub">{{ $f['sub'] }}</div>
    </div>
  </header>

  <div class="fl-atas">
    <span class="fl-stempel" style="font-size: {{ $f['stempelUkuran'] }}px">{{ $f['stempel'] }}</span>
    <dl class="fl-info">
      @if ($f['platform'])<div><dt>{{ $f['labelBeredar'] }}</dt><dd>{{ $f['platform'] }}</dd></div>@endif
      <div><dt>{{ $f['labelTanggal'] }}</dt><dd>{{ $f['tanggal'] }}</dd></div>
    </dl>
  </div>

  <div class="fl-tengah">
    <section class="fl-klaim">
      <div class="fl-klaim-teks">
        <h2>{{ $f['labelKlaim'] }}</h2>
        <p>@foreach ($f['klaim'] as $baris){{ $baris }}@if (! $loop->last)<br>@endif @endforeach</p>
      </div>
      @if ($f['gambarUri'])<img class="fl-klaim-gbr" src="{{ $f['gambarUri'] }}" width="{{ $f['gambarSisi'] }}" height="{{ $f['gambarSisi'] }}" alt="Cuplikan postingan yang beredar">@endif
    </section>
    <section class="fl-fakta">
      <h2>{{ $f['labelFakta'] }}</h2>
      <h1>@foreach ($f['judul'] as $baris){{ $baris }}@if (! $loop->last)<br>@endif @endforeach</h1>
      <p style="font-size: {{ $f['faktaUkuran'] }}px; line-height: {{ $f['faktaBaris'] }}px">@foreach ($f['fakta'] as $baris){{ $baris }}@if (! $loop->last)<br>@endif @endforeach</p>
    </section>
  </div>

  <footer class="fl-kaki">
    <div>
      <div class="fl-ajak">{{ $f['ajakan'] }}</div>
      <div class="fl-label">{{ $f['labelKaki'] }}</div>
      <div class="fl-url">{{ $f['urlTampil'] }}</div>
    </div>
    @php($n = count($f['qr']))
    <svg class="fl-qr" viewBox="-2 -2 {{ $n + 4 }} {{ $n + 4 }}" role="img" aria-label="Kode QR menuju {{ $f['urlTampil'] }}" shape-rendering="crispEdges">
      <rect x="-2" y="-2" width="{{ $n + 4 }}" height="{{ $n + 4 }}" fill="#fff"/>
      <path fill="#081632" d="@foreach ($f['qr'] as $r => $baris)@foreach ($baris as $c => $g)@if ($g)M{{ $c }} {{ $r }}h1v1h-1z @endif @endforeach @endforeach"/>
    </svg>
  </footer>
</article>
</div>
<script>
  // Poster 1080 px diperkecil agar muat di layar; cetak tetap ukuran penuh.
  (function () {
    var s = document.getElementById('skala');
    // clientWidth, bukan innerWidth: di ponsel innerWidth bisa masih lebar layout bawaan saat skrip pertama jalan.
    function f() { var k = Math.min(1, (document.documentElement.clientWidth - 32) / 1080); s.style.setProperty('--k', k); }
    f(); window.addEventListener('resize', f); window.addEventListener('load', f);
  })();
</script>
</body>
</html>
