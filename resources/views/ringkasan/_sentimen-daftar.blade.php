{{-- Postingan satu sentimen di bawah donat Statistik sentimen; jawaban GET /ringkasan/sentimen/{kode} saat baris Negatif/Netral/Positif diklik. Baca saja. --}}
@php $angka = fn ($n) => number_format((int) $n, 0, ',', '.'); @endphp
@php $ket = $sentimen.(($level ?? null) ? ' '.$level->label() : ''); @endphp
<h3 class="rk-alert-sub">{{ $angka($total) }} postingan {{ $ket }}, {{ $label }}@if ($postingan->count() < $total) · ditampilkan {{ $angka($postingan->count()) }} terbaru @endif @if (($level ?? null) && $bolehAlarm)<a class="pc-tautan" href="/alarm?{{ http_build_query(['level' => $level->value, 'verifikasi' => 'semua', 'dari' => $dari, 'sampai' => $sampai]) }}">Lihat di Data Sentimen</a>@endif</h3>
@if ($postingan->isEmpty())
  <p class="pc-kosong">Belum ada postingan {{ $ket }} pada periode ini.</p>
@else
  <ol class="rk-tt-daftar">
    @foreach ($postingan as $p)
      <li><span class="rk-tt-plat">{{ $p->platform === 'media_online' ? 'Berita' : \App\Enums\Platform::label((string) $p->platform) }}</span><span class="rk-tt-teks">{{ filled($p->ringkasan_ai) ? $p->ringkasan_ai : \Illuminate\Support\Str::limit(trim((string) $p->teks), 200) }}</span><span class="rk-sen-taut">@if ($p->tautanPublik())<a href="{{ $p->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka</a>@endif @if ($bolehAlarm && isset($isu[$p->id]))<a href="/alarm?id={{ $isu[$p->id] }}">Lihat data</a>@endif</span></li>
    @endforeach
  </ol>
@endif
