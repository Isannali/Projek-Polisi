@extends('layouts.app')

@section('judul', $polda->nama)
@section('petunjuk', 'Angka Polda ini dan rincian per Polres di bawahnya.')
@section('gaya-c', '1')
@section('kembali', '/dasbor/kapolri')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush

@section('isi')
@php
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $aktif = $polres->filter(fn ($p) => $p['isu_prioritas'] + $p['tiket_aktif'] + $p['terlambat'] > 0);
  $nol = $polres->diffKeys($aktif);
  $baris = fn ($p) => '<tr><th scope="row">'.e($p['nama']).'</th><td class="num" data-label="Data prioritas">'.number_format($p['isu_prioritas'], 0, ',', '.').'</td><td class="num" data-label="Tiket aktif">'.number_format($p['tiket_aktif'], 0, ',', '.').'</td><td class="num'.($p['terlambat'] ? ' is-merah' : '').'" data-label="Terlambat penanganan">'.number_format($p['terlambat'], 0, ',', '.').'</td></tr>';
  $kepala = '<tr><th scope="col">Polres</th><th scope="col" class="num">Data prioritas</th><th scope="col" class="num">Tiket aktif</th><th scope="col" class="num">Terlambat penanganan</th></tr>';
@endphp
<section aria-labelledby="kp-ringkas">
  <h2 id="kp-ringkas" class="fd-rt">Total {{ $polda->nama }} dan satuan di bawahnya</h2>
  <p class="pc-catatan">Angka sudah termasuk Polres dan Polsek di bawah Polda ini.</p>
  <div class="pc-putus">
    <div class="fd-card pc-putus-item {{ $ringkas['terlambat'] ? 'is-merah' : 'is-nol' }}"><span>Terlambat penanganan</span><strong>{{ $angka($ringkas['terlambat']) }}</strong><small>tiket aktif lewat batas respons</small></div>
    <div class="fd-card pc-putus-item {{ $ringkas['isu_prioritas'] ? 'is-oranye' : 'is-nol' }}"><span>Data prioritas</span><strong>{{ $angka($ringkas['isu_prioritas']) }}</strong><small>data Tinggi dan Kritis</small></div>
    <div class="fd-card pc-putus-item"><span>Tiket aktif</span><strong>{{ $angka($ringkas['tiket_aktif']) }}</strong><small>belum selesai</small></div>
  </div>
</section>

<section class="fd-card pc-card" aria-labelledby="kp-polres">
  <div class="pc-kepala"><div><h2 id="kp-polres">Polres di bawah {{ $polda->nama }}</h2><p>{{ $polres->count() }} Polres, Polresta, dan Polrestabes. Angka sudah termasuk Polsek di bawahnya.</p></div></div>
  <table class="pc-tabel"><thead>{!! $kepala !!}</thead><tbody>
  @forelse ($aktif as $p)
    {!! $baris($p) !!}
  @empty
    <tr><td colspan="4" class="pc-kosong">{{ $polres->isEmpty() ? 'Belum ada Polres terdaftar di bawah Polda ini.' : 'Semua '.$polres->count().' Polres belum punya data prioritas atau tiket aktif.' }}</td></tr>
  @endforelse
  </tbody></table>
  @if ($nol->isNotEmpty())
    <details class="pc-lagi"><summary>Tampilkan semua ({{ $polres->count() }}): {{ $nol->count() }} Polres lain angkanya nol</summary>
      <table class="pc-tabel"><thead class="fd-sr">{!! $kepala !!}</thead><tbody>@foreach ($nol as $p){!! $baris($p) !!}@endforeach</tbody></table>
    </details>
  @endif
</section>
@endsection
