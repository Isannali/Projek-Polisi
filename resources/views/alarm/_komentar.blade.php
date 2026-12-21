@php
  $k = $komentarPanel;
  $bersentimen = $k['negatif'] + $k['positif'];
@endphp
<section class="ews-komentar" aria-labelledby="ews-komentar-title" style="margin:16px 0;padding:14px 16px;border:1px solid var(--line, #e2e5ea);border-radius:12px">
  <h3 id="ews-komentar-title" style="margin:0;font-size:16px">Komentar di postingan ini</h3>
  <p class="sub" style="margin:2px 0 8px;font-size:13px">Komentar publik di bawah postingan, diambil otomatis tiap jam.</p>

  @if ($k['persen'] !== null)
    <p style="margin:0 0 8px"><strong>{{ $k['persen'] }}% negatif</strong> dari {{ number_format($bersentimen, 0, ',', '.') }} komentar</p>
  @else
    <p style="margin:0 0 8px">Baru {{ number_format($bersentimen, 0, ',', '.') }} komentar yang bisa dinilai (minimal {{ number_format($k['minimal'], 0, ',', '.') }}), jadi level sentimen dihitung dari interaksi.</p>
  @endif

  @if ($k['resmi']->isNotEmpty())
    <p style="margin:0 0 2px">Sudah dibalas akun resmi:</p>
    <ul style="margin:0 0 8px;padding-left:20px">
      @foreach ($k['resmi'] as $r)
        <li>{{ '@'.$r->akun }} ({{ $r->satuan }}) · terlihat {{ \App\Support\Zona::waktu($r->pada, 'd M H.i') }}</li>
      @endforeach
    </ul>
  @else
    <p class="callout warn" style="margin:0 0 8px">Belum ada balasan akun resmi Polda/Polres di postingan ini.</p>
  @endif

  @if ($k['negatifTerbaru']->isNotEmpty())
    <details>
      <summary style="cursor:pointer;font-weight:600;font-size:14px">Lihat contoh komentar negatif ({{ $k['negatifTerbaru']->count() }})</summary>
      @if ($k['tautan'] && $k['negatifTerbaru']->contains(fn ($c) => $c->tautan === null))<p class="sub" style="margin:6px 0 0;font-size:12px">Komentar tanpa tautan langsung (Instagram atau komentar lama): buka postingannya lalu cari nama akun di kolom komentar.</p>@endif
      <ul style="margin:6px 0 0;padding:0;list-style:none">
        @foreach ($k['negatifTerbaru'] as $c)
          <li style="padding:8px 0;border-top:1px solid var(--line, #e2e5ea)">
            <div><strong>{{ $c->akun !== null ? '@'.$c->akun : 'Tanpa nama akun' }}</strong></div>
            <div style="overflow-wrap:anywhere">{{ $c->teks }}</div>
            {{-- Tautan komentar langsung bila ada (YouTube, Facebook, X, Threads, TikTok uji coba); selain itu ke postingannya. --}}
            @if ($c->tautan)<a href="{{ $c->tautan }}" target="_blank" rel="noopener noreferrer" style="font-size:12px">Buka komentar ↗</a>
            @elseif ($k['tautan'])<a href="{{ $k['tautan'] }}" target="_blank" rel="noopener noreferrer" style="font-size:12px">Buka postingan{{ $c->akun !== null ? ', cari @'.$c->akun : '' }} ↗</a>@endif
          </li>
        @endforeach
      </ul>
    </details>
  @endif
</section>
