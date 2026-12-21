@extends('layouts.app')
@php
  $labels = ['tiktok'=>'TikTok','instagram'=>'Instagram','facebook'=>'Facebook','youtube'=>'YouTube','x'=>'X','threads'=>'Threads','media_online'=>'Media online'];
@endphp
@section('judul', 'Detail postingan · '.$labels[$platform->value])
@section('petunjuk', 'Isi postingan, angka interaksinya, serta data dan tiket yang terhubung.')
@section('gaya-c', '1')
@section('kembali', '/platform/'.$platform->value.'?rentang='.$rentang)
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush
@section('isi')
<section class="fd-card pc-card" aria-labelledby="pd-akun">
  <p class="pc-catatan">{{ $labels[$platform->value] }} · {{ $post->diambil_pada?->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y, H:i') ?: 'Waktu tidak tersedia' }}</p>
  <h2 id="pd-akun" class="pc-judul-post">{{ $post->akun ?: 'Akun tidak diketahui' }}</h2>
  @if (\Illuminate\Support\Str::startsWith($post->teks ?? '', '[DEMO]'))<span class="pc-demo">Data demo · bukan postingan sungguhan</span>@endif
  <p class="pc-teks-post">{{ $post->teks ?: 'Teks postingan tidak ada.' }}</p>
  @if ($post->tautanPublik())<a class="fd-btn fd-btn-primary pc-mulai" href="{{ $post->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka postingan asli ↗</a>@else<p class="pc-catatan">Tautan postingan asli tidak ada atau rusak.</p>@endif
  <div class="pc-stat">
    @foreach ([['Tayangan', $post->impresi_tersedia ? $post->impresi : null], ['Suka', $post->jumlah_suka], ['Komentar', $post->jumlah_komentar], ['Dibagikan', $post->jumlah_repost], ['Interaksi', $post->engagement], ['Sentimen', $post->sentimen ?: 'Belum dinilai']] as [$label, $value])
      <div><span>{{ $label }}</span><strong class="{{ is_numeric($value) ? 'fd-n' : '' }}">{{ is_numeric($value) ? number_format((int) $value, 0, ',', '.') : ($value ?? '—') }}</strong></div>
    @endforeach
  </div>
</section>
@include('partials.keterangan-metrik')

<div class="pc-dua">
  <section class="fd-card pc-card" aria-labelledby="pd-isu">
    <div class="pc-kepala"><div><h2 id="pd-isu">Data yang terhubung</h2><p>Sentimen di atas berasal dari teks postingan. Level Potensi Viral dinilai untuk data dan seluruh postingan yang terhubung.</p></div></div>
    @include('partials.keterangan-sentimen')
    <ul class="pc-daftar">
    @forelse ($isu as $item)
      <li>@alarm<a href="/alarm?id={{ $item->id }}">{{ $item->ringkasan }}</a>@else<b>{{ $item->ringkasan }}</b>@endalarm<span>{{ $item->labelTopik('Kategori tidak tersedia') }} · Level Potensi Viral data: {{ $item->level?->label() ?? $item->level ?? 'Tidak tersedia' }}</span></li>
    @empty
      <li class="pc-kosong">Tidak ada data terhubung dalam wilayah Anda.</li>
    @endforelse
    </ul>
  </section>
  <section class="fd-card pc-card" aria-labelledby="pd-tiket">
    <div class="pc-kepala"><div><h2 id="pd-tiket">Tiket terkait ({{ number_format($tiket->total(), 0, ',', '.') }})</h2><p>Tiket yang dibuat dari data yang terhubung ke postingan ini.</p></div></div>
    <ul class="pc-daftar">
    @forelse ($tiket as $item)
      <li><a href="/tiket/{{ $item->id }}"><b class="fd-n">{{ $item->nomor }}</b> {{ $item->ringkasan }}</a><span>{{ $item->status->label() }}</span></li>
    @empty
      <li class="pc-kosong">Belum ada tiket terkait dalam wilayah Anda.</li>
    @endforelse
    </ul>
    @if ($tiket->hasPages()){{ $tiket->links() }}@endif
  </section>
</div>
@endsection
