@extends('layouts.app')
@php
  $labels = ['tiktok'=>'TikTok','instagram'=>'Instagram','facebook'=>'Facebook','youtube'=>'YouTube','x'=>'X','threads'=>'Threads','media_online'=>'Media online'];
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp
@section('judul', 'Platform '.$labels[$platform->value])
@section('petunjuk', 'Tren sentimen, kategori, wilayah, dan konten terbaru dari platform ini.')
@section('gaya-c', '1')
@section('kembali', '/topik')
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush
@section('isi')
<section class="fd-toolbar fd-card" aria-label="Pilih platform dan rentang">
  <form method="get" class="fd-search-row">
    <nav class="fd-pills pc-pills-lebar" aria-label="Pilih platform">
      @foreach ($labels as $kode => $nama)<a class="fd-pill {{ $platform->value === $kode ? 'is-aktif' : '' }}" href="/platform/{{ $kode }}?rentang={{ $rentang }}" @if ($platform->value === $kode) aria-current="page" @endif>{{ $nama }}</a>@endforeach
    </nav>
    <label for="rentang" class="fd-urut-label">Rentang data</label>
    <select id="rentang" name="rentang" class="fd-select" onchange="this.form.requestSubmit()">@foreach (\App\Support\Rentang::opsi() as $kodeRentang => $labelRentang)<option value="{{ $kodeRentang }}" @selected($rentang === $kodeRentang)>{{ $labelRentang }}</option>@endforeach</select>
    <noscript><button type="submit" class="fd-btn fd-btn-primary">Terapkan</button></noscript>
  </form>
</section>
@include('partials.baris-hasil', ['jumlah' => $metrik['mention'], 'satuan' => 'postingan terkait', 'keterangan' => '· '.\App\Support\Rentang::keterangan($rentang)])

<section class="fd-card pc-card" aria-label="Angka platform">
  <div class="pc-stat">
    @foreach ([['Total tayangan', $angka($metrik['tayangan'])], ['Interaksi', $angka($metrik['engagement'])], ['Sentimen negatif', $metrik['negatif'] === null ? '—' : $metrik['negatif'].'%'], ['Akun berbeda', $angka($metrik['akun'])], ['Sentimen terhubung', $angka($metrik['alert'])], ['Tiket terkait', $angka($metrik['tiket'])]] as [$judul, $nilai])
      <div><span>{{ $judul }}</span><strong class="fd-n">{{ $nilai }}</strong></div>
    @endforeach
  </div>
  @if (auth()->user()->punyaHak(\App\Enums\Hak::MenuPeta))<a class="fd-link" href="/peta?platform={{ $platform->value }}">Lihat sebaran {{ $labels[$platform->value] }} di peta</a>@endif
</section>
@include('partials.keterangan-metrik')

<div class="pc-tiga">
  <section class="fd-card fd-rail-card" aria-labelledby="pf-tren">
    <h2 class="fd-rt" id="pf-tren">Tren sentimen</h2>
    @include('partials.keterangan-sentimen')
    @if ($tren->isEmpty())<p class="pc-catatan">Belum ada sentimen yang dinilai.</p>
    @else
      @php
        $maksTren = max([1, ...$tren->map(fn ($nilai) => (int) $nilai->sum())->values()->all()]);
        $awalTren = \Illuminate\Support\Carbon::parse($tren->keys()->first())->locale('id')->translatedFormat('j M');
        $akhirTren = \Illuminate\Support\Carbon::parse($tren->keys()->last())->locale('id')->translatedFormat('j M');
      @endphp
      <div class="pc-legenda"><span><i class="pc-sw pc-neg" aria-hidden="true"></i>Negatif</span><span><i class="pc-sw pc-net" aria-hidden="true"></i>Netral</span><span><i class="pc-sw pc-pos" aria-hidden="true"></i>Positif</span></div>
      <div class="pc-tren" role="img" aria-label="Tren sentimen harian">
        @foreach ($tren as $tanggal => $nilai)
          <div title="{{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('j M') }} · negatif {{ $nilai->get('negatif', 0) }}, netral {{ $nilai->get('netral', 0) }}, positif {{ $nilai->get('positif', 0) }}" style="height:{{ max(6, (int) $nilai->sum() / $maksTren * 100) }}%">
            <i class="pc-neg" style="flex:{{ $nilai->get('negatif', 0) }}"></i><i class="pc-net" style="flex:{{ $nilai->get('netral', 0) }}"></i><i class="pc-pos" style="flex:{{ $nilai->get('positif', 0) }}"></i>
          </div>
        @endforeach
      </div>
      <div class="pc-sumbu"><span>{{ $awalTren }}</span>@if ($akhirTren !== $awalTren)<span>{{ $akhirTren }}</span>@endif</div>
      <p class="pc-catatan">Total konten yang sudah dinilai: {{ $angka($tren->flatten()->sum()) }}</p>
    @endif
  </section>
  <section class="fd-card fd-rail-card" aria-labelledby="pf-kategori">
    <h2 class="fd-rt" id="pf-kategori">Kategori data teratas</h2>
    <p class="pc-catatan">Kategori dengan data terbanyak pada rentang ini.</p>
    @forelse ($topik as $item)<div class="pc-baris-nilai"><span>{{ \App\Support\Kategori::label($item->topik) }}</span><b><span class="fd-n">{{ $item->jumlah }}</span> data</b></div>@empty<p class="pc-catatan">Belum ada kategori data dalam rentang ini.</p>@endforelse
  </section>
  <section class="fd-card fd-rail-card" aria-labelledby="pf-wilayah">
    <h2 class="fd-rt" id="pf-wilayah">Wilayah terhubung</h2>
    <p class="pc-catatan">Wilayah yang datanya memuat konten platform ini. Pilih wilayah untuk melihat postingannya.</p>
    @forelse ($wilayah as $item)<div class="pc-baris-nilai"><a class="pc-tautan" href="/platform/{{ $platform->value }}/wilayah/{{ $item->id }}?rentang={{ $rentang }}">{{ $item->nama }}</a><b><span class="fd-n">{{ $item->jumlah }}</span> data</b></div>@empty<p class="pc-catatan">Belum ada wilayah terhubung dalam rentang ini.</p>@endforelse
  </section>
</div>

<section class="fd-card pc-card" aria-labelledby="pf-konten">
  <div class="pc-kepala"><div><h2 id="pf-konten">Konten terbaru</h2><p>{{ \App\Support\Rentang::keterangan($rentang) }}</p></div></div>
  <table class="pc-tabel">
    <thead><tr><th scope="col">Konten</th><th scope="col">Waktu</th><th scope="col">Akun</th><th scope="col">Sentimen</th><th scope="col" class="num">Tayangan</th><th scope="col" class="num">Suka</th><th scope="col" class="num">Komentar</th><th scope="col" class="num">Dibagikan</th><th scope="col" class="num">Interaksi</th></tr></thead>
    <tbody>
    @forelse ($posts as $post)
      <tr>
        <th scope="row" class="pc-konten"><a href="/platform/{{ $platform->value }}/post/{{ $post->id }}?rentang={{ $rentang }}">{{ \Illuminate\Support\Str::limit($post->teks, 220) ?: 'Lihat detail postingan' }}</a>@if (\Illuminate\Support\Str::startsWith($post->teks ?? '', '[DEMO]'))<span class="pc-demo">Data demo</span>@endif @if ($post->tautanPublik())<a class="pc-sub" href="{{ $post->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka postingan asli ↗</a>@endif</th>
        <td data-label="Waktu">{{ $post->diambil_pada?->timezone(\App\Support\Zona::nama())->translatedFormat('d M H:i') }}</td>
        <td data-label="Akun">{{ $post->akun ?: '—' }}</td>
        <td data-label="Sentimen">{{ $post->sentimen ?: 'Belum dinilai' }}</td>
        <td class="num" data-label="Tayangan">{{ $post->impresi_tersedia ? $angka($post->impresi) : '—' }}</td>
        <td class="num" data-label="Suka">{{ $post->jumlah_suka === null ? '—' : $angka($post->jumlah_suka) }}</td>
        <td class="num" data-label="Komentar">{{ $post->jumlah_komentar === null ? '—' : $angka($post->jumlah_komentar) }}</td>
        <td class="num" data-label="Dibagikan">{{ $post->jumlah_repost === null ? '—' : $angka($post->jumlah_repost) }}</td>
        <td class="num" data-label="Interaksi">{{ $angka($post->engagement) }}</td>
      </tr>
    @empty
      <tr><td colspan="9" class="pc-kosong">Belum ada konten terhubung untuk platform dan rentang ini.</td></tr>
    @endforelse
    </tbody>
  </table>
  @if ($posts->hasPages())<nav aria-label="Halaman konten">{{ $posts->links() }}</nav>@endif
</section>
@endsection
