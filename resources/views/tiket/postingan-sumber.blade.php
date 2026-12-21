<article class="tk-ref-item">
  <div class="tk-ref-meta">{{ $labelPlatform[$sumber->platform] ?? $sumber->platform }}@if ($sumber->akun) · {{ $sumber->akun }}@endif · {{ $sumber->diambil_pada?->copy()->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y H:i') }}</div>
  <p>{{ $sumber->teks }}</p>
  @include('partials.metrik-postingan')
  @include('partials.komentar-terbaca', ['s' => $sumber])
</article>
