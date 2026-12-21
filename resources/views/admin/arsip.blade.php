@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Tiket & arsip')
@section('petunjuk', 'Arsip konten lama per bulan, batas waktu penanganan tiket, dan lama penyimpanan data.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
@php
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp
<div class="pg-admin-params adc-rapat">
  @if (session('status'))
    <div class="callout good" role="status">{{ session('status') }}</div>
  @endif
  @foreach ($errors->all() as $galat)
    <div class="callout bad" role="alert">{{ $galat }}</div>
  @endforeach

  {{-- Alur tiga langkah per bulan: unduh, simpan di server internal, hapus dari SAS. --}}
  <section class="card panel" aria-labelledby="judul-cara-arsip">
    <div class="panel-head">
      <div>
        <h3 id="judul-cara-arsip">Cara mengarsipkan</h3>
        <p class="sub">Konten media sosial yang lebih tua dari <strong>{{ $angka($hari) }} hari</strong> diarsipkan per bulan. Sentimen dan tiket tidak ikut terhapus.</p>
      </div>
    </div>
    <ol class="adc-alur">
      <li><b>Unduh arsip</b><span>Berkas ZIP berisi postingan dan komentar satu bulan.</span></li>
      <li><b>Simpan di server internal</b><span>Berkas memuat nama akun dan teks komentar. Simpan di tempat yang aman.</span></li>
      <li><b>Hapus dari SAS</b><span>Setelah arsip tersimpan, hapus datanya dari SAS untuk menghemat ruang.</span></li>
    </ol>
    <p class="adc-bantu">Penghapusan otomatis tiap malam: <strong>{{ $retensiOtomatis ? 'aktif' : 'nonaktif' }}</strong>{{ $retensiOtomatis ? ', hanya untuk bulan yang arsipnya sudah diunduh.' : '. Data hanya dihapus lewat tombol di bawah.' }} Diatur di <a href="#grup-retensi">Penyimpanan data</a> di bawah.</p>
  </section>

  <section class="card panel" aria-labelledby="judul-arsip">
    <div class="panel-head"><div><h3 id="judul-arsip">Arsip per bulan</h3><p class="sub">Bulan yang kontennya sudah melewati masa simpan, beserta status arsipnya.</p></div></div>
    @forelse ($bulan as $b)
      @php
        $a = $b['arsip'];
        // Bulan terhapus yang terisi data susulan diperlakukan seperti belum diunduh.
        $dihapus = $a?->dihapus_pada && $b['postingan'] === 0;
        $diunduh = $a?->diunduh_pada && ! $a?->dihapus_pada;
        [$kelas, $status] = match (true) {
            $dihapus => ['is-kunci', 'Dihapus dari SAS'],
            $diunduh => ['is-bebas', 'Sudah diunduh'],
            (bool) $a?->dihapus_pada => ['is-bulan', 'Ada data susulan, belum diunduh'],
            default => ['is-bulan', 'Belum diunduh'],
        };
      @endphp
      <div class="adc-param adc-bulan">
        <div>
          <span class="adc-param-judul">{{ $b['label'] }}</span>
          <span class="adc-bantu">{{ $angka($b['postingan']) }} postingan · {{ $angka($b['komentar']) }} komentar</span>
          <span class="adc-param-meta">
            <span class="adc-lencana {{ $kelas }}">{{ $status }}</span>
            @if ($dihapus)
              <span>{{ \App\Support\Zona::waktu($a->dihapus_pada) }} oleh {{ $a->penghapus?->nama ?? 'penghapusan otomatis' }}</span>
            @elseif ($diunduh)
              <span>{{ \App\Support\Zona::waktu($a->diunduh_pada) }} oleh {{ $a->pengunduh?->nama ?? '—' }}</span>
            @endif
          </span>
        </div>
        @unless ($dihapus)
          <div class="adc-bulan-aksi">
            <a class="fd-btn {{ $diunduh ? 'fd-btn-outline' : 'fd-btn-primary' }}" href="/admin/arsip/{{ $b['periode'] }}/unduh">{{ $diunduh ? 'Unduh lagi' : 'Unduh arsip' }}</a>
            @if ($diunduh)
              <form method="post" action="/admin/arsip/{{ $b['periode'] }}/hapus" class="adc-hapus" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Hapus data '.$b['label'].' dari SAS? Tindakan ini tidak bisa dibatalkan.') }})">
                @csrf
                <label class="adc-centang"><input type="checkbox" name="sudah_disimpan" value="1" required> Arsip sudah saya simpan di server internal</label>
                <button class="fd-btn adc-btn-bahaya">Hapus dari SAS</button>
              </form>
            @endif
          </div>
        @endunless
      </div>
    @empty
      <div class="adc-kosong">
        <strong>Belum ada bulan yang bisa diarsipkan</strong>
        <p class="adc-bantu">Semua data masih lebih muda dari {{ $angka($hari) }} hari.@if ($pertamaBisa) Arsip pertama tersedia mulai <strong>{{ $pertamaBisa->locale('id')->translatedFormat('j F Y') }}</strong>.@endif</p>
      </div>
    @endforelse
  </section>
  @include('admin._parameter-grup', ['kodeGrup' => ['tiket', 'retensi'], 'tanpaGalat' => true])
</div>
@endsection
