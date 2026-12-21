@extends('layouts.app')
@php
  $labels = ['tiktok'=>'TikTok','instagram'=>'Instagram','facebook'=>'Facebook','youtube'=>'YouTube','x'=>'X','threads'=>'Threads','media_online'=>'Media online'];
  $labelRentang = \App\Support\Rentang::keterangan($rentang);
  $urutanLabel = ['tayangan'=>'Tayangan terbanyak','terbaru'=>'Terbaru','interaksi'=>'Interaksi tertinggi'];
  $interaksiRate = fn ($post) => $post->impresi_tersedia && $post->impresi > 0 ? number_format($post->engagement / $post->impresi * 100, 2, ',', '.').'%' : '—';
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp
@section('judul', 'Konten wilayah · '.$satuan->nama)
@section('petunjuk', 'Postingan platform ini yang terhubung ke data di wilayah tersebut.')
@section('gaya-c', '1')
@section('kembali', '/platform/'.$platform->value.'?rentang='.$rentang)
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush
@section('isi')
<section class="fd-toolbar fd-card" aria-label="Urutkan postingan">
  <div class="fd-search-row">
    <nav class="fd-pills pc-pills-lebar" aria-label="Urutkan postingan">@foreach ($urutanLabel as $kode => $label)<a class="fd-pill {{ $urutan === $kode ? 'is-aktif' : '' }}" href="{{ request()->fullUrlWithQuery(['urutan' => $kode, 'page' => null]) }}" @if ($urutan === $kode) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
    <a class="fd-btn-outline" href="{{ request()->fullUrlWithQuery(['unduh' => '1']) }}">Unduh CSV</a>
  </div>
</section>
@include('partials.baris-hasil', ['jumlah' => $metrik['post'], 'satuan' => 'postingan '.$labels[$platform->value], 'keterangan' => 'di '.$satuan->nama.' · '.$labelRentang])

<section class="fd-card pc-card" aria-label="Ringkasan konten wilayah">
  <div class="pc-stat">
    @foreach ([['Data terkait', $jumlahIsu, ''], ['Akun sumber', $metrik['akun'], ''], ['Total tayangan', $metrik['tayangan'], 'menurut laporan platform'], ['Total interaksi', $metrik['interaksi'], 'suka, komentar, dan bagikan'], ['Tiket terkait', $jumlahTiket, 'dalam wilayah Anda']] as [$label, $jumlah, $catatan])
      <div><span>{{ $label }}</span><strong class="fd-n">{{ $angka($jumlah) }}</strong>@if ($catatan)<small>{{ $catatan }}</small>@endif</div>
    @endforeach
  </div>
</section>
@include('partials.keterangan-metrik')

<section class="fd-card pc-card" aria-labelledby="rg-posts-title">
  <div class="pc-kepala"><div><h2 id="rg-posts-title">Postingan</h2><p>Terhubung ke data wilayah ini dan masih dalam wilayah peran Anda.</p></div></div>
  @include('partials.keterangan-sentimen')
  <table class="pc-tabel">
    <thead><tr><th scope="col">Konten</th><th scope="col">Waktu</th><th scope="col">Akun</th><th scope="col" class="num">Tayangan</th><th scope="col" class="num">Suka</th><th scope="col" class="num">Komentar</th><th scope="col" class="num">Dibagikan</th><th scope="col" class="num">Interaksi</th><th scope="col" class="num">Tingkat interaksi</th><th scope="col">Sentimen</th></tr></thead>
    <tbody>
    @forelse ($posts as $post)
      <tr>
        <th scope="row" class="pc-konten"><a href="/platform/{{ $platform->value }}/post/{{ $post->id }}?rentang={{ $rentang }}">{{ \Illuminate\Support\Str::limit($post->teks, 180) ?: 'Lihat detail postingan' }}</a>@if (\Illuminate\Support\Str::startsWith($post->teks ?? '', '[DEMO]'))<span class="pc-demo">Data demo</span>@endif @if ($post->tautanPublik())<a class="pc-sub" href="{{ $post->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka postingan asli ↗</a>@endif</th>
        <td data-label="Waktu">{{ $post->diambil_pada?->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y') ?: '—' }} {{ $post->diambil_pada?->timezone(\App\Support\Zona::nama())->format('H.i') }} {{ \App\Support\Zona::label() }}</td>
        <td data-label="Akun">{{ $post->akun ?: '—' }}</td>
        <td class="num" data-label="Tayangan">{{ $post->impresi_tersedia ? $angka($post->impresi) : '—' }}</td>
        <td class="num" data-label="Suka">{{ $post->jumlah_suka === null ? '—' : $angka($post->jumlah_suka) }}</td>
        <td class="num" data-label="Komentar">{{ $post->jumlah_komentar === null ? '—' : $angka($post->jumlah_komentar) }}</td>
        <td class="num" data-label="Dibagikan">{{ $post->jumlah_repost === null ? '—' : $angka($post->jumlah_repost) }}</td>
        <td class="num" data-label="Interaksi">{{ $angka($post->engagement) }}</td>
        <td class="num" data-label="Tingkat interaksi">{{ $interaksiRate($post) }}</td>
        <td data-label="Sentimen">{{ $post->sentimen ?: '—' }}</td>
      </tr>
    @empty
      <tr><td colspan="10" class="pc-kosong">Belum ada postingan {{ $labels[$platform->value] }} terhubung ke data di {{ $satuan->nama }} untuk rentang yang dipilih. Postingan masuk di sini saat pengambilan data menemukan konten yang menyebut wilayah ini. <a href="/platform/{{ $platform->value }}?rentang={{ $rentang }}">Kembali ke {{ $labels[$platform->value] }}</a></td></tr>
    @endforelse
    </tbody>
  </table>
  <p class="pc-catatan">Angka tayangan mengikuti laporan platform saat data terakhir diambil. Tingkat interaksi = interaksi dibagi tayangan, dikali 100%. Tanda "—" berarti angkanya belum ada dari platform.</p>
  @if ($posts->hasPages())<nav aria-label="Halaman postingan">{{ $posts->links() }}</nav>@endif
</section>
@endsection
