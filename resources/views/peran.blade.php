@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Pilih peran')
@section('petunjuk', 'Peran aktif menentukan menu yang tampil, tindakan yang boleh dilakukan, dan wilayah data yang terlihat. Mengganti peran tidak membuat Anda keluar dari akun. Pilihan berlaku sampai Anda menggantinya lagi atau keluar.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
<div class="adc-rapat">
@if (session('perlu_peran'))
<div class="callout" role="alert">Akun Anda punya beberapa peran. Pilih peran yang mau dipakai sekarang.</div>
@endif
<div class="adc-peran-grid">
  @foreach ($tugas as $item)
    @php($aktif = $item->id === $dipilih)
    <form method="post" action="/peran" class="card{{ $aktif ? ' is-aktif' : '' }}"@if ($aktif) aria-current="true"@endif>
      @csrf
      <input type="hidden" name="penugasan_id" value="{{ $item->id }}">
      <h3>{{ $item->peran->nama }}</h3>
      <div class="sub">Wilayah: {{ $item->cakupan->nama }}</div>
      <div class="sub">{{ $item->peran->dasar->deskripsi() }}</div>
      @if ($aktif)
        <button type="submit" class="fd-btn-outline" disabled>Sedang dipakai</button>
      @else
        <button type="submit" class="fd-btn fd-btn-primary" aria-label="Pakai peran {{ $item->peran->nama }}">Pakai peran ini</button>
      @endif
    </form>
  @endforeach
</div>
</div>
@endsection
