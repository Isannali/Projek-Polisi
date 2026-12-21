@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Ubah berita')
@section('kembali', '/admin/berita')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
<div class="pg-admin-news adc-rapat">
  <p class="adc-lede">{{ $berita->judul }} · <span class="adc-status {{ $berita->tampil ? 'is-ok' : '' }}">{{ $berita->tampil ? 'Dipublikasikan' : 'Disembunyikan' }}</span></p>
  @if ($errors->any())
    <div class="callout bad" role="alert">Periksa kembali isian berita.</div>
  @endif

  <section class="card panel" aria-labelledby="judul-isi-berita">
    <div class="panel-head"><div><h3 id="judul-isi-berita">Isi berita</h3><p class="sub">Perubahan langsung terlihat di halaman publik bila berita dipublikasikan.</p></div></div>
    @include('admin._berita-form', ['berita' => $berita, 'action' => '/admin/berita/'.$berita->id])
  </section>
</div>
@endsection
