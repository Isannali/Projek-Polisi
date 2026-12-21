{{-- Ringkasan satu topik besar atau kasus di dialog Topik teramai (9 Des 2026): semua postingannya pada periode halaman, sama dengan angka barisnya. Baca saja. --}}
@php
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $tampil = 10;
@endphp
<div class="pc-kepala"><div>
  <h2>{{ $label }}</h2>
  <p>@if ($level)<span class="badge {{ $level->kelasBadge() }}">{{ $level->label() }}</span> @endif{{ $kasus > 1 ? $angka($kasus).' kasus · ' : '' }}{{ $angka($konten->count()) }} postingan {{ $periode }}</p>
</div></div>
<div class="rk-angka-tiga">
  <div><span>Postingan</span><strong>{{ $angka($konten->count()) }}</strong></div>
  <div><span>Sentimen negatif</span><strong>{{ $persenNegatif !== null ? $persenNegatif.'%' : '—' }}</strong></div>
  <div><span>Interaksi</span><strong>{{ $angka($engagement) }}</strong></div>
</div>
<dl class="rk-ks-fakta">
  <div><dt>Sumber</dt><dd>{{ $platformKonten->isNotEmpty() ? $platformKonten->map(fn ($n, $p) => \App\Enums\Platform::label($p).' '.$angka($n))->implode(' · ') : 'Belum ada sumber' }}</dd></div>
</dl>
@if ($konten->isNotEmpty())
  <h3 class="rk-alert-sub">{{ $konten->count() > $tampil ? 'Postingan paling ramai · '.$tampil.' dari '.$angka($konten->count()) : 'Postingan · '.$konten->count() }}</h3>
  <ol class="rk-tt-daftar">
    @foreach ($konten->take($tampil) as $k)
      <li><span class="rk-tt-plat">{{ \App\Enums\Platform::label((string) $k->platform) }}</span><span class="rk-tt-teks">{{ filled($k->ringkasan_ai) ? $k->ringkasan_ai : \Illuminate\Support\Str::limit(trim((string) $k->teks), 200) }}</span>@if ($k->tautanPublik())<a href="{{ $k->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka</a>@endif</li>
    @endforeach
  </ol>
@endif
