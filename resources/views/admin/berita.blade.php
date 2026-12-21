@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Berita')
@section('petunjuk', 'Berita kegiatan yang tampil di halaman publik. Tambah, ubah, atau sembunyikan berita di sini.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
@php
  // shortcut: saring dan urut di tampilan karena daftar berita kecil dan dimuat utuh; pindah ke query bila berita mencapai ratusan.
  $q = is_string(request('q')) ? mb_substr(trim(request('q')), 0, 120) : '';
  $status = in_array(request('status'), ['tampil', 'sembunyi'], true) ? request('status') : null;
  $urut = request('urut') === 'baru' ? 'baru' : '';
  $tampil = $berita
    ->when($q !== '', fn ($c) => $c->filter(fn ($b) => str_contains(mb_strtolower($b->judul.' '.$b->ringkasan), mb_strtolower($q))))
    ->when($status, fn ($c) => $c->where('tampil', $status === 'tampil'))
    ->when($urut === 'baru', fn ($c) => $c->sortByDesc(fn ($b) => $b->tanggal?->timestamp ?? 0));
  $param = array_filter(['q' => $q, 'status' => $status, 'urut' => $urut], fn ($nilai) => $nilai !== null && $nilai !== '');
  $tautan = fn (array $ubah) => '/admin/berita'.(($s = http_build_query(array_filter(array_merge($param, $ubah), fn ($nilai) => $nilai !== null && $nilai !== ''))) ? '?'.$s : '');
  $chip = [];
  if ($q !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$q.'”', 'hapus' => $tautan(['q' => null])]; }
  if ($status) { $chip[] = ['label' => 'Status', 'nilai' => $status === 'tampil' ? 'Dipublikasikan' : 'Disembunyikan', 'hapus' => $tautan(['status' => null])]; }
  if ($urut) { $chip[] = ['label' => 'Urutan', 'nilai' => 'Tanggal terbaru', 'hapus' => $tautan(['urut' => null])]; }
  $jumlahTampil = $berita->where('tampil', true)->count();
@endphp
<div class="pg-admin-news adc-rapat">
  @if (session('ok'))
    <div class="callout good" role="status">{{ session('ok') }}</div>
  @endif
  @if ($errors->any())
    <div class="callout bad" role="alert">Periksa kembali isian berita.</div>
  @endif

  @include('partials.bilah-alat', [
    'aksi' => '/admin/berita', 'q' => $q, 'placeholder' => 'Cari judul atau ringkasan berita…', 'jumlahFilter' => $status ? 1 : 0,
    'urut' => $urut, 'opsiUrut' => ['' => 'Urutan tampil', 'baru' => 'Tanggal terbaru'],
    'filterView' => 'admin._berita-filter', 'filterData' => ['status' => $status], 'aturUlang' => $tautan(['status' => null]),
  ])

  <div class="adc-hasil-baris">
    @include('partials.baris-hasil', ['jumlah' => $tampil->count(), 'satuan' => 'berita', 'keterangan' => 'dari '.$berita->count().' · '.$jumlahTampil.' dipublikasikan', 'chip' => $chip, 'hapusSemua' => '/admin/berita'])
    <a class="fd-btn fd-btn-primary" href="#tambah-berita">Tambah berita</a>
  </div>

  <section class="card panel" aria-label="Daftar berita">
    <p class="sub">Berita dipublikasikan tampil di halaman kegiatan publik. Sembunyikan untuk menariknya tanpa menghapus.</p>
    @if ($tampil->isEmpty())
      <p class="adc-kosong">{{ $berita->isEmpty() ? 'Belum ada berita. Berita muncul di halaman publik setelah ditambahkan dan dipublikasikan.' : 'Tidak ada berita yang cocok dengan pencarian atau filter ini.' }}</p>
    @else
    <div class="table-wrap">
      <table class="tix adc-kartu">
        <thead>
          <tr><th scope="col">Judul</th><th scope="col">Tanggal</th><th scope="col">Urutan</th><th scope="col">Status</th><th scope="col"><span class="fd-sr">Tindakan</span></th></tr>
        </thead>
        <tbody>
        @foreach ($tampil as $item)
          <tr>
            <td>
              <strong>{{ $item->judul }}</strong>
              <div class="adc-berita-slug">/kegiatan/{{ $item->slug }}</div>
            </td>
            <td data-label="Tanggal">{{ $item->tanggal?->translatedFormat('d M Y') ?? '—' }}</td>
            <td data-label="Urutan" class="fd-n">{{ $item->urutan }}</td>
            <td data-label="Status"><span class="adc-status {{ $item->tampil ? 'is-ok' : '' }}">{{ $item->tampil ? 'Dipublikasikan' : 'Disembunyikan' }}</span></td>
            <td>
              <div class="adc-tombol">
                <a class="fd-btn fd-btn-primary" href="/admin/berita/{{ $item->id }}">Ubah</a>
                <form method="post" action="/admin/berita/{{ $item->id }}/tampil">
                  @csrf
                  <button class="fd-btn-outline">{{ $item->tampil ? 'Sembunyikan' : 'Publikasikan' }}</button>
                </form>
              </div>
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
    @endif
  </section>

  <section class="card panel" id="tambah-berita" aria-labelledby="judul-tambah-berita">
    <div class="panel-head">
      <div>
        <h3 id="judul-tambah-berita">Tambah berita</h3>
        <p class="sub">Dokumentasi kegiatan untuk halaman berita publik.</p>
      </div>
    </div>
    @include('admin._berita-form', ['berita' => null, 'action' => '/admin/berita'])
  </section>
</div>
@endsection
