@extends('layouts.app')

@section('gaya-c', '1')

@section('judul', 'Notifikasi')
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/evaluasi-c.css?v={{ filemtime(public_path('assets/css/evaluasi-c.css')) }}">
@endpush

@section('isi')
<div class="fd-hasil ev-ntf-hasil">
  <span class="fd-hasil-teks"><b>{{ number_format($daftar->total(), 0, ',', '.') }} notifikasi</b> · {{ number_format($belumDibaca, 0, ',', '.') }} belum dibaca</span>
  @if ($belumDibaca > 0)
    <form method="post" action="{{ route('notifikasi.baca-semua') }}" class="ev-ntf-semua">@csrf<button class="fd-btn fd-btn-outline" type="submit">Tandai semua dibaca</button></form>
  @endif
</div>
<p class="ev-sub">Untuk <b>{{ auth()->user()->nama }}</b> · {{ auth()->user()->perananAktif()->first()?->nama ?? 'Peran belum dipilih' }}. Notifikasi hanya ditampilkan kepada akun penerima.</p>

  <section class="fd-card ev-ntf" aria-label="Daftar notifikasi">
    @forelse ($daftar as $item)
      @php($payload = $item->data ?? [])
      <article class="ev-ntf-item{{ $item->read_at ? '' : ' is-baru' }}">
        <span class="ev-ntf-titik" aria-hidden="true"></span>
        <div class="ev-ntf-isi">
          <h3 class="ev-ntf-judul">{{ $payload['judul'] ?? 'Pembaruan sistem' }}</h3>
          <p class="ev-ntf-pesan">{{ $payload['pesan'] ?? 'Ada pembaruan pada akun Anda.' }}</p>
          <div class="ev-ntf-meta">{{ $item->created_at?->timezone(\App\Support\Zona::nama())->translatedFormat('D, d M Y · H.i') }} {{ \App\Support\Zona::label() }} · {{ $item->read_at ? 'Dibaca' : 'Belum dibaca' }}</div>
        </div>
        <div class="ev-ntf-aksi">
          @if ($item->tautan_aman)<a class="fd-btn {{ $item->read_at ? 'fd-btn-outline' : 'fd-btn-primary' }}" href="{{ $item->tautan_aman }}">Buka halaman terkait</a>@endif
          @if (! $item->read_at)
          <form method="post" action="{{ route('notifikasi.baca', $item->id) }}">@csrf<button class="fd-btn fd-btn-ghost" type="submit">Tandai dibaca</button></form>
          @endif
        </div>
      </article>
    @empty
      <div class="ev-kosong ev-ntf-kosong">Belum ada notifikasi untuk akun ini. Notifikasi masuk otomatis saat ada peringatan dini, tiket baru, penugasan, atau pengingat batas penanganan yang ditujukan ke Anda. Daftar penyebabnya ada di bawah.</div>
    @endforelse
    @if ($daftar->hasPages())<div class="ev-ntf-pager">{{ $daftar->links() }}</div>@endif
  </section>

  <details class="fd-card ev-kartu ev-aturan" aria-labelledby="ntf-alur" @if ($daftar->isEmpty()) open @endif>
    <summary><h2 id="ntf-alur">Siapa yang menerima notifikasi?</h2></summary>
    <ul class="ev-penerima">
      <li><b>Peringatan dini</b> Dikirim kepada semua akun Mabes yang aktif.</li>
      <li><b>Tiket baru</b> Dikirim kepada Supervisor dan Piket SPKT aktif dalam wilayah tujuan. Jika tujuan tiket adalah Polda, Operator Polda tersebut juga menerima notifikasi.</li>
      <li><b>Pengingat batas penanganan</b> Dikirim kepada Supervisor dan Piket SPKT dalam wilayah tiket. Eskalasi dikirim kepada akun Mabes yang aktif dalam wilayah satuan tiket. Perpanjangan batas penanganan dikirim ke Supervisor dan Piket SPKT dalam wilayah.</li>
      <li><b>Peringatan gangguan sistem</b> Hanya dikirim kepada akun Super Admin aktif.</li>
    </ul>
  </details>
@endsection
