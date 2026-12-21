{{-- Baris hasil gaya C, tepat di bawah bilah alat. Pakai: @include('partials.baris-hasil', ['jumlah' => 4, 'satuan' => 'topik', 'keterangan' => 'dari 33 postingan · 24 jam terakhir', 'chip' => [['label' => 'Cari', 'nilai' => '“malang”', 'hapus' => $url]], 'hapusSemua' => '/topik']) --}}
<div class="fd-hasil" role="status">
  <span class="fd-hasil-teks"><b>{{ number_format((int) $jumlah, 0, ',', '.') }} {{ $satuan }}</b>@if (filled($keterangan ?? null)) {{ $keterangan }}@endif</span>
  @foreach ($chip ?? [] as $c)
    <span class="fd-chip">{{ $c['label'] }}: {{ $c['nilai'] }} <a class="fd-x" href="{{ $c['hapus'] }}" aria-label="Hapus filter {{ mb_strtolower($c['label']) }}">×</a></span>
  @endforeach
  @if (($chip ?? []) && filled($hapusSemua ?? null))<a class="fd-hapus-semua" href="{{ $hapusSemua }}">Hapus semua</a>@endif
</div>
