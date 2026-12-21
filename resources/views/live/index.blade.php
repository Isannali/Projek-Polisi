@extends('layouts.app')

@section('gaya-c', '1')
@section('kembali', '/alarm')

@section('judul', 'Siaran live')
@section('petunjuk', 'Siaran live dari akun TikTok dan YouTube yang dipantau, beserta daftar akunnya.')
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/antrean.css?v={{ filemtime(public_path('assets/css/antrean.css')) }}">
@endpush

@section('isi')
@php($sedangLive = $siaran->whereNull('selesai_pada')->count())
@include('partials.baris-hasil', ['jumlah' => $sedangLive, 'satuan' => 'sedang live', 'keterangan' => 'dari '.$siaran->count().' siaran terpantau · '.count($akun).' akun TikTok dan YouTube dipantau', 'chip' => [], 'hapusSemua' => null])

<section class="fd-card lv-daftar" aria-labelledby="live-daftar">
  <div class="lv-kepala">
    <h2 id="live-daftar">Siaran terpantau</h2>
    <p class="fd-muted">50 terbaru, yang sedang live di atas. Komentar live hanya dibaca untuk YouTube.</p>
  </div>
  @forelse ($siaran as $s)
    <article class="lv-baris">
      <span class="lv-status{{ $s->selesai_pada ? '' : ' is-live' }}">{{ $s->selesai_pada ? 'Selesai' : 'Sedang live' }}</span>
      <div class="lv-isi">
        <a class="lv-judul" href="{{ $s->tautan }}" target="_blank" rel="noopener noreferrer">{{ $s->judul ?: 'Buka siaran' }}</a>
        <div class="fd-muted">{{ \App\Enums\Platform::label($s->platform) }} {{ $s->akun }} · terakhir terlihat {{ \App\Support\Zona::waktu($s->terakhir_pada) }}</div>
        @if ($s->komentar_dicek && $s->contoh_negatif)
          <details class="lv-contoh"><summary>Contoh komentar negatif</summary><ul>@foreach ($s->contoh_negatif as $teks)<li>{{ $teks }}</li>@endforeach</ul></details>
        @endif
      </div>
      <dl class="lv-angka">
        <div><dt>Penonton</dt><dd>{{ $s->penonton === null ? '–' : number_format($s->penonton, 0, ',', '.') }}</dd></div>
        <div><dt>Komentar negatif</dt><dd>{{ $s->komentar_dicek ? $s->komentar_negatif.' dari '.$s->komentar_dicek : '–' }}</dd></div>
      </dl>
    </article>
  @empty
    <p class="lv-kosong">{{ $akun === [] ? 'Belum ada akun yang dipantau.' : 'Belum ada siaran live dari akun yang dipantau.' }}@if ($bolehAtur && $akun === []) Tambahkan tautan akun di bawah.@endif</p>
  @endforelse
</section>

@if ($bolehAtur)
  <section class="fd-card lv-atur" aria-labelledby="live-akun">
    <h2 id="live-akun">Akun yang dipantau</h2>
    <p class="fd-muted">Satu tautan per baris. Setiap akun menambah pemakaian kredit tiap kali dicek. Kosongkan untuk berhenti memantau.</p>
    <form method="post" action="{{ route('live.akun') }}">
      @csrf
      <label for="live-input">Tautan profil TikTok atau kanal YouTube</label>
      <textarea id="live-input" name="akun" rows="6" placeholder="https://www.tiktok.com/@namaakun&#10;https://www.youtube.com/@namakanal">{{ old('akun', implode("\n", array_column($akun, 'tautan'))) }}</textarea>
      @error('akun')<div class="lv-galat" role="alert">{{ $message }}</div>@enderror
      <div><button class="fd-btn fd-btn-primary" type="submit">Simpan akun</button></div>
    </form>
  </section>
@endif
@endsection
