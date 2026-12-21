@extends('layouts.app')

@section('judul', 'Hasil pencarian')
@section('petunjuk', 'Cari nomor tiket, nomor aduan, wilayah, atau isi data. Hasil mengikuti wilayah peran Anda.')
@section('gaya-c', '1')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush

@section('isi')
@include('partials.bilah-alat', ['aksi' => '/cari', 'q' => $q, 'placeholder' => 'Cari nomor tiket, nomor aduan, wilayah, atau isi data…'])
@if ($q !== '')
  @include('partials.baris-hasil', ['jumlah' => collect($hasil)->sum(fn ($items) => $items->count()), 'satuan' => 'hasil', 'keterangan' => 'untuk “'.$q.'” · sesuai wilayah Anda', 'chip' => [], 'hapusSemua' => null])
  <div class="pc-dua">
    @foreach ($hasil as $kategori => $items)
      <section class="fd-card pc-card" aria-labelledby="hasil-{{ $loop->index }}">
        <div class="pc-kepala"><h2 id="hasil-{{ $loop->index }}">{{ $kategori }} <span class="fd-muted">({{ $items->count() }})</span></h2></div>
        @if ($items->isEmpty())
          <p class="pc-catatan">Tidak ada hasil untuk “{{ $q }}”. Coba nomor tiket, nomor aduan, nama wilayah, atau kata dari ringkasan data.</p>
        @else
          <ul class="pc-daftar">
            @foreach ($items as [$judul, $ringkas, $tautan])
              <li><a href="{{ $tautan }}">{{ $judul }}</a>@if (filled($ringkas))<span>{{ \Illuminate\Support\Str::limit($ringkas, 150) }}</span>@endif</li>
            @endforeach
          </ul>
        @endif
      </section>
    @endforeach
  </div>
  @if (! $hasil)<p class="pc-catatan">Tidak ada menu pencarian yang boleh Anda buka.</p>@endif
@else
  <p class="pc-catatan">Ketik kata kunci di kolom di atas. Hasil mengikuti menu yang boleh Anda buka.</p>
@endif
@endsection
