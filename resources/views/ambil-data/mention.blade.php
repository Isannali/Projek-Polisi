{{-- Mention base: tab ketiga di bawah Data Sentimen. Semua pengguna melihat mention akun resmi dalam cakupannya (DashboardService::mentionAkunResmi,
     20 satuan teratas dengan lima contoh), dengan cari, urut, dan pil platform. Pengambilan datanya lewat POST /ambil-data/mention (tanpa formulir di halaman ini).
     Dulu halaman Mention Sosmed (/mention), digabung 9 Des 2026. --}}
@extends('layouts.app')
@section('gaya-c', '1')
@section('judul', 'Mention base')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@include('partials.gaya-rk')
@endpush

@section('aksi-kepala')
@include('partials.periode-pilih', ['aksi' => '/ambil-data/mention'])
@endsection

@section('isi')
@php
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $dasar = '/ambil-data/mention';
  $labelSentimen = ['negatif' => 'Negatif', 'netral' => 'Netral', 'positif' => 'Positif', 'belum' => 'Belum dinilai'];
  $ket = $rk['label'].($platformTerpilih ? ' · '.($platformTerpilih === 'lain' ? 'Media lain' : \App\Enums\Platform::label($platformTerpilih)) : '').($sentimen ? ' · '.$labelSentimen[$sentimen] : '');
  $tanpaQ = $dasar.'?'.http_build_query(\Illuminate\Support\Arr::except($rk['lain'], ['q', 'urut']) + ['periode' => $rk['periode']] + ($rk['periode'] === 'rentang' ? ['dari' => $rk['dari'], 'sampai' => $rk['sampai']] : []) + ($platformTerpilih ? ['platform' => $platformTerpilih] : []) + ($sentimen ? ['sentimen' => $sentimen] : []));
  $tanpaPolda = $dasar.'?'.http_build_query(\Illuminate\Support\Arr::except(request()->query(), ['polda', 'buka', 'n']));
  $chip = array_values(array_filter([$q !== '' ? ['label' => 'Cari', 'nilai' => '“'.$q.'”', 'hapus' => $tanpaQ] : null, $polda ? ['label' => 'Wilayah', 'nilai' => $polda->nama, 'hapus' => $tanpaPolda] : null]));
  $isiUrut = match ($urut) {
    'positif' => 'Positif, lalu Netral, Negatif (Rendah, Sedang, Tinggi, Kritis), dan Belum dinilai.',
    'terbaru' => 'terbaru dulu.',
    'terlama' => 'terlama dulu.',
    default => 'Negatif (Kritis, Tinggi, Sedang, Rendah), lalu Netral, Positif, dan Belum dinilai.',
  };
  $satuanUrut = match ($urut) { 'negatif' => 'porsi negatif terbesar', 'positif' => 'porsi positif terbesar', default => 'mention terbanyak' };
@endphp
<div class="fd mb-halaman">
  @include('partials.bilah-alat', [
    'aksi' => $dasar, 'q' => $q, 'placeholder' => 'Cari Kapolri, akun, atau satuan, mis. @humas…',
    'urut' => $urut, 'opsiUrut' => ['jumlah' => 'Terbanyak', 'negatif' => 'Paling negatif', 'positif' => 'Paling positif', 'terbaru' => 'Terbaru', 'terlama' => 'Terlama'],
    'filterView' => $poldaPilihan->isNotEmpty() ? 'ambil-data._mention-filter' : null, 'filterData' => ['poldaPilihan' => $poldaPilihan, 'polda' => $polda],
    'jumlahFilter' => $polda ? 1 : 0, 'aturUlang' => $tanpaPolda,
    'tersembunyi' => ['periode' => $rk['periode'], 'dari' => $rk['periode'] === 'rentang' ? $rk['dari'] : null, 'sampai' => $rk['periode'] === 'rentang' ? $rk['sampai'] : null, 'platform' => $platformTerpilih, 'sentimen' => $sentimen],
    'pilView' => 'ambil-data._mention-pil', 'pilData' => ['men' => $men, 'rk' => $rk, 'q' => $q, 'urut' => $urut, 'platformPilihan' => $platformPilihan, 'platformTerpilih' => $platformTerpilih, 'sentimen' => $sentimen, 'belumDinilai' => $belumDinilai, 'angka' => $angka, 'polda' => $polda],
  ])
  @include('partials.baris-hasil', ['jumlah' => $men['total'], 'satuan' => 'mention', 'keterangan' => $ket,
    'chip' => $chip, 'hapusSemua' => $dasar])
  <section class="fd-card mn-kartu" aria-labelledby="mn-judul">
    <h2 id="mn-judul">Mention akun resmi</h2>
    {{-- Keterangan dilipat (QC 16 Des): tertutup bawaan, dibuka lewat ringkasannya. --}}
    @if ($men['daftar'] !== [] || $belumDinilai > 0)
      <details class="mn-ket">
        <summary>Keterangan daftar @if ($belumDinilai > 0)<span>· {{ $angka($belumDinilai) }} data belum dinilai</span>@endif</summary>
        <div class="mn-ket-isi">
        @if ($bolehAlarm && $men['daftar'] !== [])<p class="sub">Pilih nama satuan untuk membuka datanya di Data Sentimen.</p>@endif
        @if ($belumDinilai > 0)<p class="sub">{{ $angka($belumDinilai) }} data belum dinilai Autonomus. Postingan yang terbit 7 hari terakhir dinilai bergilir tiap jam, mulai dari yang Kritis dan yang menyebut Kapolri.</p>@endif
        @if ($men['daftar'] !== [])<p class="sub">Satuan diurutkan dari {{ $satuanUrut }}. Postingan di tiap satuan: {{ $isiUrut }}</p>
        <p class="sub">Tanda di tiap baris menunjukkan sentimennya. Postingan negatif juga diberi level: Kritis, Tinggi, Sedang, atau Rendah.</p>@endif
        </div>
      </details>
    @endif
    @include('ringkasan._mention-daftar', ['tautanBuka' => fn ($id, $n) => $dasar.'?'.http_build_query(\Illuminate\Support\Arr::except(request()->query(), ['buka', 'n']) + ['buka' => $id, 'n' => $n]).'#mn-'.$id])
  </section>
</div>
<style>
  .mb-halaman { display:grid; grid-template-columns:minmax(0,1fr); gap:var(--sp-4); align-items:start; }
  .mn-kartu { display:grid; gap:var(--sp-2); padding:var(--sp-5); min-width:0; }
  .mn-kartu h2 { margin:0; font-size:var(--fs-16); font-weight:var(--fw-judul); overflow-wrap:anywhere; }
  .mn-kartu .sub { margin:0; font-size:var(--fs-14); color:var(--fd-muted); }
  .mn-ket-isi { display:grid; gap:var(--sp-2); padding-bottom:var(--sp-2); }
  .mn-ket > summary { cursor:pointer; min-height:44px; display:flex; align-items:center; gap:var(--sp-1); font-size:var(--fs-14); font-weight:var(--fw-judul); color:var(--fd-muted); width:max-content; max-width:100%; }
  .mn-ket > summary span { font-weight:400; }
  .mn-kartu .pc-kosong { padding:var(--sp-2) 0 0; }
  .mn-kartu .rk-mn-semua { margin:var(--sp-2) 0 0; font-size:var(--fs-14); }
  .mn-kartu .rk-mn-teks, .mn-kartu .rk-mn-label { overflow-wrap:anywhere; }
  @media (max-width:760px) { .mn-kartu { padding:var(--sp-5) 20px; } }
</style>
@endsection
