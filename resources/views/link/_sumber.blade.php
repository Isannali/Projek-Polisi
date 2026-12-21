{{-- Postingan sumber untuk penerima link: capture lalu teks tiap postingan dengan tautannya. --}}
@if ($tiket->capture_path)<img src="/p/{{ $token }}/capture" alt="Tangkapan layar postingan sumber">@endif
@forelse ($sumber as $s)
  <article class="mf-sumber"><p>{{ $s->teks }}</p>@if ($s->tautanPublik())<a href="{{ $s->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka postingan ↗</a>@endif</article>
@empty
  @unless ($tiket->capture_path)<p>Postingan sumber belum tersedia.</p>@endunless
@endforelse
