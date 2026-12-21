<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
<title>Pantau {{ $tiket->nomor }} · SAS</title>
<link rel="icon" type="image/png" href="/assets/img/logo-emblem.png?v={{ filemtime(public_path('assets/img/logo-emblem.png')) }}">
<style>
:root{--bg:#F1F5F9;--kartu:#fff;--teks:#0F172A;--redup:#526077;--garis:#E3E8F0;--biru:#1E5EFF;--hijau:#16A34A}
@media (prefers-color-scheme:dark){:root{--bg:#0B1220;--kartu:#131C2E;--teks:#E6EBF5;--redup:#9AA8C0;--garis:#243049}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--teks);font-family:system-ui,-apple-system,'Segoe UI',sans-serif;line-height:1.5}
main{max-width:720px;margin:0 auto;padding:20px 16px 40px;display:flex;flex-direction:column;gap:16px}
.kartu{background:var(--kartu);border:1px solid var(--garis);border-radius:16px;padding:18px 20px}
h1{font-size:22px;line-height:1.3;margin:6px 0 10px}h2{font-size:16px;margin:0 0 12px}
.merek{font-size:12px;letter-spacing:.08em;font-weight:700;color:var(--redup)}.meta{font-size:13px;color:var(--redup)}
.chip{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;background:#E8EEFF;color:#1E3A8A}
.chip.selesai{background:#DCFCE7;color:#166534}
ol.tahap{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(5,1fr);gap:6px}
ol.tahap li{text-align:center;font-size:12px;color:var(--redup)}
ol.tahap .bar{display:block;height:6px;border-radius:3px;background:var(--garis);margin-bottom:6px}
ol.tahap li.done .bar{background:var(--hijau)}ol.tahap li.now .bar{background:var(--biru)}
ol.tahap li.done,ol.tahap li.now{color:var(--teks)}ol.tahap b{display:block;font-size:13px}
.kejadian{display:flex;gap:12px;padding:8px 0;border-top:1px solid var(--garis)}.kejadian:first-of-type{border-top:0}
.kejadian time{flex:none;width:96px;font-size:13px;color:var(--redup)}
.bukti{padding:10px 0;border-top:1px solid var(--garis)}.bukti:first-of-type{border-top:0}
.bukti img,.bukti video{display:block;max-width:100%;max-height:420px;margin-top:8px;border-radius:10px}
a{color:var(--biru)}
.lgk{padding:8px 0;border-top:1px solid var(--garis)}.lgk.hapus b{text-decoration:line-through;color:var(--redup)}.lgk .ok{color:var(--hijau);font-weight:700}
.lgk .kom{margin:4px 0 0 12px;padding-left:10px;border-left:3px solid var(--garis);font-size:14px}
</style>
<link rel="stylesheet" href="/assets/css/u-tiket.css?v={{ filemtime(public_path('assets/css/u-tiket.css')) }}">
</head>
<body>
<main>
  <section class="kartu">
    <div class="merek">SAS · PANTAU PENANGANAN</div>
    <h1>{{ $tiket->ringkasan }}</h1>
    <span class="chip {{ $tiket->status->value === 'tertangani' ? 'selesai' : '' }}">{{ $tiket->status->label() }}</span>
    <p class="meta tk-u-pmt10">{{ $tiket->nomor }} · {{ $tiket->satuanTujuan->nama }}<br>Diperbarui {{ ($tiket->statusLog->last()?->waktu ?? $tiket->created_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y H.i') }} WIB</p>
  </section>

  <section class="kartu" aria-label="Tahap penanganan">
    <h2>Sampai di mana penanganannya</h2>
    <ol class="tahap">
      @foreach ($langkah as $tahap)
        <li class="{{ $tahap['selesai'] ? 'done' : ($tahap['sekarang'] ? 'now' : '') }}"><span class="bar"></span><b>{{ $tahap['label'] }}</b>{{ $tahap['waktu'] ? $tahap['waktu']->copy()->timezone('Asia/Jakarta')->translatedFormat('d M H.i') : ($tahap['sekarang'] ? 'Sekarang' : '—') }}</li>
      @endforeach
    </ol>
  </section>

  <section class="kartu">
    <h2>Langkah penanganan</h2>
    @php $adaLangkah = false; @endphp
    @foreach ($tiket->disposisi as $d)
      @continue($d->perintahSemua->isEmpty())
      @php $adaLangkah = true; $aktif = $d->perintahSemua->whereNull('dihapus_pada'); @endphp
      <h3 style="font-size:14px;margin:12px 0 2px">{{ $d->penerima() }}</h3>
      <p class="meta">{{ $aktif->whereNotNull('selesai_pada')->count() }} dari {{ $aktif->count() }} langkah dilaksanakan</p>
      @foreach ($d->perintahSemua as $p)
        <div class="lgk {{ $p->dihapus_pada ? 'hapus' : '' }}">
          <b>{{ $p->teks }}</b>
          @if ($p->ditambah_penerima)<span class="meta">· Ditambahkan penerima</span>@endif
          <div class="meta">
            @if ($p->dihapus_pada)Dihapus penerima {{ $p->dihapus_pada->copy()->timezone('Asia/Jakarta')->translatedFormat('d M H.i') }}
            @elseif ($p->selesai_pada)<span class="ok">✓ Dilaksanakan {{ $p->selesai_pada->copy()->timezone('Asia/Jakarta')->translatedFormat('d M H.i') }}</span>
            @else Belum @endif
          </div>
          @foreach ($p->komentar as $k)
            <div class="kom"><span class="meta">{{ $k->created_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M H.i') }} · {{ $k->penulis }}</span><br>{{ $k->teks }}</div>
          @endforeach
        </div>
      @endforeach
    @endforeach
    @unless ($adaLangkah)<p class="meta">Belum ada langkah penanganan.</p>@endunless
  </section>

  <section class="kartu">
    <h2>Riwayat penanganan</h2>
    <div class="kejadian"><time>{{ $tiket->created_at->timezone('Asia/Jakarta')->translatedFormat('d M H.i') }}</time><b>Tiket dibuat</b></div>
    @foreach ($tiket->statusLog as $log)
      <div class="kejadian"><time>{{ $log->waktu->timezone('Asia/Jakarta')->translatedFormat('d M H.i') }}</time><b>{{ $log->ke->label() }}</b></div>
    @endforeach
  </section>

  <section class="kartu">
    <h2>Bukti penanganan</h2>
    @forelse ($tiket->bukti as $bukti)
      <article class="bukti">
        <b>{{ $bukti->labelTahap() }} · {{ ucfirst($bukti->jenis) }}</b> <span class="meta">· {{ $bukti->waktu->timezone('Asia/Jakarta')->translatedFormat('d M Y H.i') }} WIB</span>
        @if ($bukti->berkas_path && $bukti->jenis === 'video')
          <video controls preload="metadata" src="{{ route('pantau.bukti', [$token, $bukti->id, 'v' => $bukti->versi()]) }}"></video>
        @elseif ($bukti->berkas_path && $bukti->jenis === 'dokumen')
          <p class="tk-u-pmt6"><a href="{{ route('pantau.bukti', [$token, $bukti->id, 'v' => $bukti->versi()]) }}">Unduh dokumen (PDF)</a></p>
        @elseif ($bukti->berkas_path)
          <img src="{{ route('pantau.bukti', [$token, $bukti->id, 'v' => $bukti->versi()]) }}" alt="Bukti foto {{ $bukti->id }}" loading="lazy">
        @endif
        @foreach ($bukti->daftarTautan() as $tautan)
          <p class="tk-u-pmt6"><span class="meta">Tautan {{ \App\Models\TiketBukti::labelTautan($tautan) }}</span><br><a href="{{ $tautan }}" target="_blank" rel="noopener noreferrer" style="overflow-wrap:anywhere">{{ $tautan }}</a></p>
        @endforeach
      </article>
    @empty
      <p class="meta tk-u-m0">Belum ada bukti yang diunggah.</p>
    @endforelse
  </section>

  <p class="meta tk-u-ta-c">Halaman ini hanya untuk dilihat. Isinya selalu yang terbaru. Pemberi tautan bisa menutup halaman ini kapan saja.</p>
</main>
</body>
</html>
