@extends('layouts.app')

@php
  $queryPeta = http_build_query(\App\Support\Pilihan::kueri($filter));
@endphp
@section('judul', $title.' · Peta')
@section('petunjuk', 'Rincian angka yang Anda pilih di Peta, sesuai wilayah dan rentang waktunya.')
@section('gaya-c', '1')
@section('kembali', '/peta'.($queryPeta ? '?'.$queryPeta : ''))

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
<link rel="stylesheet" href="/assets/css/tiket-c.css?v={{ filemtime(public_path('assets/css/tiket-c.css')) }}">
@endpush

@section('isi')
@php
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $satuanHasil = ['postingan' => 'postingan berbeda', 'tiket' => 'tiket terbuka', 'sla' => 'tiket terlambat penanganan', 'satuan' => 'satuan'][$metrik];
  $waktu = fn ($w) => \App\Support\Zona::waktu($w);
@endphp
@if ($tanpaCakupanTiket)
  <p class="pc-catatan">Data tiket hanya bisa dilihat peran yang punya wilayah penanganan tiket.</p>
@else
  @include('partials.baris-hasil', [
    'jumlah' => $aggregateTotal, 'satuan' => $satuanHasil,
    'keterangan' => $satuanDipilih ? 'di '.$satuanDipilih->nama.($satuanDipilih->jenis === 'polda' ? ' dan satuan di bawahnya' : '') : 'sesuai angka di Peta',
    'chip' => $satuanDipilih ? [['label' => 'Satuan', 'nilai' => $satuanDipilih->nama, 'hapus' => '/peta/rincian/'.$metrik.($queryPeta ? '?'.$queryPeta : '')]] : [],
  ])
  @if ($catatan && $total !== $aggregateTotal)
    <p class="pc-catatan">{{ $catatan }} Baris yang bisa dibuka: {{ $angka($total) }}.</p>
  @endif
@endif

@if (! $tanpaCakupanTiket)
<section class="fd-card pc-card" aria-label="{{ $title }}">
  <table class="pc-tabel">
    @if ($metrik === 'satuan')
      <thead><tr><th scope="col">Satuan</th><th scope="col">Kesatuan</th></tr></thead>
      <tbody>@forelse ($rows as $item)<tr><th scope="row">{{ $item->nama }}</th><td data-label="Kesatuan">{{ ucfirst($item->jenis) }}</td></tr>@empty<tr><td colspan="2" class="pc-kosong">Tidak ada satuan di wilayah Anda.</td></tr>@endforelse</tbody>
    @elseif ($metrik === 'postingan')
      <thead><tr><th scope="col">Konten</th><th scope="col">Waktu</th><th scope="col">Platform</th><th scope="col" class="num">Suka</th><th scope="col" class="num">Komentar</th><th scope="col">Sumber</th></tr></thead>
      <tbody>@forelse ($rows as $item)
        @php($platformSlug = $item->platform === 'facebook_group' ? 'facebook' : $item->platform)
        <tr>
          <th scope="row"><a href="/platform/{{ $platformSlug }}/post/{{ $item->id }}?rentang=90h">{{ \Illuminate\Support\Str::limit($item->teks, 220) ?: 'Lihat detail postingan' }}</a></th>
          <td data-label="Waktu">{{ $waktu($item->diambil_pada) }}</td>
          <td data-label="Platform">{{ \App\Enums\Platform::label((string) $item->platform) }}</td>
          <td class="num" data-label="Suka">{{ $item->jumlah_suka !== null ? $angka($item->jumlah_suka) : '—' }}</td>
          <td class="num" data-label="Komentar">{{ $item->jumlah_komentar !== null ? $angka($item->jumlah_komentar) : '—' }}</td>
          <td data-label="Sumber">@if ($item->tautanPublik())<a href="{{ $item->tautanPublik() }}" target="_blank" rel="noopener">Buka sumber</a>@else—@endif</td>
        </tr>
      @empty<tr><td colspan="6" class="pc-kosong">Tidak ada postingan yang bisa ditampilkan di wilayah Anda.</td></tr>@endforelse</tbody>
    @else
      <thead><tr><th scope="col">Nomor</th><th scope="col">Ringkasan</th><th scope="col">Satuan tujuan</th><th scope="col">Status</th><th scope="col">Batas penanganan</th></tr></thead>
      <tbody>@forelse ($rows as $item)
        <tr>
          <th scope="row"><a class="fd-n" href="/tiket/{{ $item->id }}">{{ $item->nomor }}</a></th>
          <td class="pc-isi" data-label="Ringkasan">{{ $item->ringkasan }}</td>
          <td data-label="Satuan tujuan">{{ $item->satuanTujuan?->nama ?? '—' }}</td>
          <td data-label="Status"><span class="tc-st {{ $item->status->kelas() }}">{{ $item->status->label() }}</span></td>
          <td data-label="Batas penanganan" class="{{ $item->sla_batas_at?->isPast() ? 'is-merah' : '' }}">{{ $waktu($item->sla_batas_at) }}</td>
        </tr>
      @empty<tr><td colspan="5" class="pc-kosong">{{ $metrik === 'sla' ? 'Tidak ada tiket terlambat penanganan. Tiket masuk ke daftar ini saat batas penanganannya terlewati dan belum selesai.' : 'Tidak ada tiket terbuka di wilayah Anda. Tiket dibuat Mabes dari sentimen yang sudah diverifikasi.' }} <a href="/tiket">Buka daftar tiket</a></td></tr>@endforelse</tbody>
    @endif
  </table>
  @if ($rows instanceof \Illuminate\Contracts\Pagination\Paginator && $rows->hasPages())
    <nav aria-label="Halaman rincian">{{ $rows->links() }}</nav>
  @endif
</section>
@endif

{{-- Daftar respon dulu, baru ajakan membuat respon baru: halaman ini untuk melihat respon yang sudah ada. --}}
@if ($metrik === 'tiket')
  @include('tiket._buat-tiket', ['wilayahEws' => $satuanDipilih && $satuanDipilih->jenis !== 'polda' ? $satuanDipilih->id : null])
@endif
@endsection
