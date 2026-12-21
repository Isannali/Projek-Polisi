{{-- Peringatan pengambilan data berhenti (siklus berhasil terakhir lebih tua dari 2x interval). Admin diberi petunjuk perbaikan; peran lain hanya diberi tahu data terlambat. --}}
@php
  $basi = app(\App\Services\Ingesti\StatusPengambilan::class)->terlambat();
  $adminPengambilan = auth()->user()->punyaHak(\App\Enums\Hak::AdminKonfigurasi);
  $waktuBasi = $basi ? \App\Support\Zona::waktu($basi['sejak'], 'd M H.i') : null;
@endphp
{{-- Selama pengambilan berjalan, banner atas (partials.kepala-c) yang memberi tahu; peringatan berhenti disembunyikan. --}}
@if (! empty($scrapNow) && $scrapNow['menunggu'])
@elseif ($basi)
  <div class="callout warn" role="alert" data-pengambilan-basi>
    @if ($adminPengambilan)
      <strong>Pengambilan data berhenti sejak {{ $waktuBasi }} ({{ \App\Support\Zona::durasi($basi['menit']) }}).</strong>
      Jadwal otomatis per jam tidak berjalan. Hubungi tim teknis untuk menyalakannya lagi.
      @unless (request()->is('admin/pengambilan'))<a class="tautan-aksi" href="/admin/pengambilan#pg-scraping">Lihat status pengambilan</a>@endunless
    @else
      Data terakhir diperbarui {{ $waktuBasi }} (terlambat).
    @endif
  </div>
@endif
