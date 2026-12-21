@extends('layouts.app')
@section('galat-lokal', '1')
@section('gaya-c', '1')

@section('judul', 'Rekap bulanan')
@section('petunjuk', 'Susun rekap bulanan dan unduh arsip PDF yang sudah jadi.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/evaluasi-c.css?v={{ filemtime(public_path('assets/css/evaluasi-c.css')) }}">
@endpush

@section('isi')
@php
  $sekarang = now('Asia/Jakarta');
  $minta = request('periode');
  $default = is_string($minta) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $minta) ? $minta : $sekarang->copy()->subMonthNoOverflow()->format('Y-m');
  $rekap->loadMissing('penyusun');
  $ada = $rekap->pluck('periode')->values();
@endphp
<div class="pg-admin-rekap ev-rekap">
  <section class="fd-card ev-kartu" aria-labelledby="rekap-susun">
    <div class="ev-kepala"><h2 id="rekap-susun">Susun rekap baru</h2></div>
    <p class="ev-sub">Rekap adalah arsip PDF bulanan untuk Mabes. PDF bulanan di menu Laporan membutuhkan rekap ini. Yang bisa menyusun: Operator Pemantau dan Super Admin.</p>
    <ol class="ev-langkah">
      <li>
        <b>Pilih bulan yang sudah selesai.</b>
        <span>Rekap berisi data bulan itu pada saat disusun. Menyusun bulan yang sudah ada akan mengganti PDF lama.</span>
        <form method="post" action="/admin/rekap" class="ev-rekap-form" id="rekap-form">
          @csrf
          <label for="rekap-periode">Bulan</label>
          <input id="rekap-periode" name="periode" type="month" required pattern="\d{4}-\d{2}" value="{{ old('periode', $default) }}" max="{{ $sekarang->copy()->subMonthNoOverflow()->format('Y-m') }}">
          <button class="fd-btn fd-btn-primary">Susun rekap</button>
        </form>
        <span class="ev-peringatan" id="rekap-ganti" hidden>Rekap bulan ini sudah ada. Menyusun lagi akan menggantinya dengan versi baru.</span>
        @error('periode')<span class="ev-galat" role="alert">{{ $message }}</span>@enderror
      </li>
      <li>
        <b>Klik "Susun rekap".</b>
        <span>Sistem membuat PDF A4 beserta kode keaslian (SHA-256) untuk membuktikan berkasnya asli.</span>
      </li>
      <li>
        <b>Unduh, lalu kirim.</b>
        <span>Unduh PDF dari arsip di bawah atau dari menu <a href="/laporan">Laporan</a>, lalu kirim ke pimpinan lewat jalur surat dinas.</span>
      </li>
    </ol>
  </section>
  <script>
    (function () {
      var ada = @json($ada), f = document.getElementById('rekap-form'), i = document.getElementById('rekap-periode'), w = document.getElementById('rekap-ganti');
      function cek() { w.hidden = ada.indexOf(i.value) < 0; }
      i.addEventListener('input', cek); cek();
      f.addEventListener('submit', function (e) {
        if (ada.indexOf(i.value) >= 0 && !confirm('Rekap ' + i.value + ' sudah ada dan akan diganti dengan versi baru. Lanjutkan?')) e.preventDefault();
      });
    })();
  </script>

  <section class="fd-card ev-kartu" aria-labelledby="rekap-arsip">
    <div class="ev-kepala"><h2 id="rekap-arsip">Arsip rekap bulanan</h2></div>
    <p class="ev-sub">Dokumen PDF siap unduh beserta kode keaslian (SHA-256).</p>
    <div class="ev-tabel-wrap">
      <table class="ev-tabel">
        <thead>
          <tr><th scope="col">Periode</th><th scope="col">Disusun</th><th scope="col">Disusun oleh</th><th scope="col">SHA-256</th><th scope="col">Unduh</th></tr>
        </thead>
        <tbody>
        @forelse ($rekap as $item)
          <tr>
            <td data-label="Periode"><b>{{ $item->periode }}</b></td>
            <td data-label="Disusun">{{ $item->dibuat_pada->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y H:i') }}</td>
            <td data-label="Disusun oleh">{{ $item->penyusun?->nama ?? '-' }}</td>
            <td data-label="SHA-256" class="ev-sha">{{ $item->sha256 }}</td>
            <td data-label="Unduh"><a class="fd-btn fd-btn-outline" href="/admin/rekap/{{ $item->periode }}/unduh" aria-label="Unduh PDF rekap {{ $item->periode }}">Unduh PDF</a></td>
          </tr>
        @empty
          <tr><td colspan="5">Belum ada rekap. Susun rekap pertama dengan memilih bulan di atas.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </section>
</div>
@endsection
