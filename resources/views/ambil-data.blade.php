{{-- Ambil data sekarang: tab di bawah Data Sentimen (Revisi QC 9 Des 2026, REV-04/05). Dulu di bilah alat Topik, dan kotak hasilnya
     mendorong filter dan daftar topik ke bawah. Isi dan perilakunya tetap partial dasbor._ambil-cepat dan assets/js/ambil-cepat.js. --}}
@extends('layouts.app')
@section('gaya-c', '1')
@section('judul', 'Ambil data')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/ambil-cepat.css?v={{ filemtime(public_path('assets/css/ambil-cepat.css')) }}">
@endpush

@section('isi')
<div class="fd abk-halaman">
  <section class="fd-card abk-panel" aria-label="Ambil data sekarang">
    <div class="abk-panel-kepala">
      <p>Pengambilan otomatis berjalan tiap jam. Pakai pilihan di bawah bila data perlu diambil sekarang.</p>
    </div>
    @include('partials.scrap-catatan', ['kelas' => 'sub', 'scrapNow' => ['aktif' => config('ews.sumber.driver') === 'apify']])
    @include('dasbor._ambil-cepat', ['bagian' => 'setup'])
  </section>
  @include('dasbor._ambil-cepat', ['bagian' => 'hasil'])
</div>
@endsection

@push('skrip')
<script src="/assets/js/ambil-cepat.js?v={{ filemtime(public_path('assets/js/ambil-cepat.js')) }}" defer></script>
@endpush
