@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Hoaks')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/tiket-c.css?v={{ filemtime(public_path('assets/css/tiket-c.css')) }}">
@endpush

@section('isi')
@php
  $param = ['q' => $cari, 'status' => $status];
  $tautan = fn (array $ubah) => '/hoaks'.(($p = http_build_query(array_filter(array_merge($param, $ubah), fn ($nilai) => $nilai !== null && $nilai !== ''))) ? '?'.$p : '');
  $namaStatus = ['belum' => 'Belum ada e-flyer', 'ada' => 'Ada e-flyer'];
  $pil = [
    ['label' => 'Semua', 'jumlah' => $jumlahTiket, 'url' => $tautan(['status' => null]), 'aktif' => ! $status],
    ['label' => $namaStatus['belum'], 'jumlah' => $jumlahBelum, 'url' => $tautan(['status' => 'belum']), 'aktif' => $status === 'belum'],
    ['label' => $namaStatus['ada'], 'jumlah' => $jumlahAda, 'url' => $tautan(['status' => 'ada']), 'aktif' => $status === 'ada'],
  ];
  $chip = [];
  if ($cari !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$cari.'”', 'hapus' => $tautan(['q' => null])]; }
  if ($status) { $chip[] = ['label' => 'Klarifikasi', 'nilai' => $namaStatus[$status], 'hapus' => $tautan(['status' => null])]; }
@endphp

@include('partials.bilah-alat', [
  'aksi' => '/hoaks', 'q' => $cari, 'placeholder' => 'Cari nomor tiket atau ringkasan…', 'tersembunyi' => ['status' => $status],
  'pilView' => 'tiket._pil', 'pilData' => ['pil' => $pil, 'labelPil' => 'Status klarifikasi'],
])

<div class="tc-hasil">
  @include('partials.baris-hasil', ['jumlah' => $tiket->total(), 'satuan' => 'tiket hoaks', 'keterangan' => 'hasil cek lapangan · e-flyer opsional, dibuat bila Humas perlu', 'chip' => $chip, 'hapusSemua' => '/hoaks'])
</div>

<section class="fd-card tc-daftar" aria-label="Daftar tiket hoaks">
  @if ($tiket->isNotEmpty())<div class="tc-kepala has-aksi" aria-hidden="true"><span>Tiket</span><span>Klarifikasi</span><span>Satuan</span><span></span></div>@endif
  @forelse ($tiket as $item)
    @php($draf = $klarifikasi[$item->id] ?? null)
    <article class="tc-baris has-aksi">
      <div class="tc-utama">
        <a class="tc-judul" href="/hoaks/{{ $item->id }}">{{ $item->ringkasan }}</a>
        <div class="tc-meta fd-n">{{ $item->nomor }}</div>
      </div>
      <div><span class="fd-sr">Klarifikasi: </span>
        @if (! $draf)<span class="tc-st">Belum dibuat</span>@else<span class="tc-st st-check">Sudah dibuat</span>@endif
      </div>
      <div class="tc-meta"><span class="fd-sr">Satuan: </span>{{ $item->satuanTujuan->nama }}</div>
      <div class="tc-aksi tc-aksi-tumpuk">
        @php($label = ! $draf ? 'Tulis klarifikasi' : 'Buka klarifikasi')<a class="fd-btn fd-btn-primary" href="/hoaks/{{ $item->id }}" aria-label="{{ $label }} {{ $item->nomor }}">{{ $label }}</a>
        @if ($draf)<a class="fd-btn fd-btn-outline" href="/hoaks/{{ $item->id }}/flyer" target="_blank" rel="noopener" aria-label="Buka e-flyer {{ $item->nomor }}">E-flyer</a>@endif
      </div>
    </article>
  @empty
    <div class="fd-kosong" role="status">
      <h2>Tidak ada tiket hoaks{{ $chip ? ' yang cocok' : ' untuk Anda' }}</h2>
      <p>Tiket muncul di sini saat hasil cek lapangan sebuah tiket dicatat sebagai Hoaks.</p>
      @if ($chip)<a class="fd-btn fd-btn-primary" href="/hoaks">Tampilkan semua status</a>@elseif (auth()->user()->punyaHak(\App\Enums\Hak::TiketLihat))<a class="fd-btn fd-btn-outline" href="/tiket">Buka daftar tiket</a>@endif
    </div>
  @endforelse
</section>
<div class="fd-foot">{{ $tiket->links() }}</div>
@endsection
