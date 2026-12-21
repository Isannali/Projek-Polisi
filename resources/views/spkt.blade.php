@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Baru masuk')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/tiket-c.css?v={{ filemtime(public_path('assets/css/tiket-c.css')) }}">
@endpush

@section('isi')
@use('App\Enums\StatusTiket')
@use('App\Support\Zona')
@php
  $pengguna = auth()->user();
  $sekarang = now();
  $menitKe = fn ($waktu) => (int) $sekarang->diffInMinutes($waktu, false);
  $param = ['q' => $cari, 'status' => $statusSaring];
  $tautan = fn (array $ubah) => '/spkt'.(($p = http_build_query(array_filter(array_merge($param, $ubah), fn ($nilai) => $nilai !== null && $nilai !== ''))) ? '?'.$p : '');
  $pil = [
    ['label' => 'Semua', 'jumlah' => $jumlahTerkirim + $jumlahDalam, 'url' => $tautan(['status' => null]), 'aktif' => ! $statusSaring],
    ['label' => StatusTiket::Terkirim->label(), 'jumlah' => $jumlahTerkirim, 'url' => $tautan(['status' => StatusTiket::Terkirim->value]), 'aktif' => $statusSaring === StatusTiket::Terkirim->value],
    ['label' => StatusTiket::DalamPenanganan->label(), 'jumlah' => $jumlahDalam, 'url' => $tautan(['status' => StatusTiket::DalamPenanganan->value]), 'aktif' => $statusSaring === StatusTiket::DalamPenanganan->value],
  ];
  $chip = [];
  if ($cari !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$cari.'”', 'hapus' => $tautan(['q' => null])]; }
  if ($statusSaring) { $chip[] = ['label' => 'Status', 'nilai' => StatusTiket::from($statusSaring)->label(), 'hapus' => $tautan(['status' => null])]; }
@endphp

@if ($modePantau)<p class="fd-muted"><b>Mode pantau.</b> Anda melihat tiket baru masuk di satuan dalam wilayah Anda. Yang menangani adalah piket satuan tujuan.</p>@endif

@include('partials.bilah-alat', [
  'aksi' => '/spkt', 'q' => $cari, 'placeholder' => 'Cari nomor tiket atau ringkasan…', 'tersembunyi' => ['status' => $statusSaring],
  'pilView' => 'tiket._pil', 'pilData' => ['pil' => $pil, 'labelPil' => 'Status tiket baru masuk'],
])

<div class="tc-hasil">
  @include('partials.baris-hasil', ['jumlah' => $tiket->total(), 'satuan' => 'tiket', 'keterangan' => 'menunggu atau sedang ditangani · urut batas penanganan terdekat', 'chip' => $chip, 'hapusSemua' => '/spkt'])
  <span class="tc-hasil-aksi">
    @if ($jumlahValidasi && $pengguna->punyaHak(\App\Enums\Hak::TiketLihat))<a class="fd-btn fd-btn-outline" href="/tiket?status=menunggu_validasi">{{ $jumlahValidasi }} menunggu validasi</a>@endif
    @if ($jumlahLewat && $pengguna->punyaHak(\App\Enums\Hak::MenuEskalasi))<a class="fd-btn fd-btn-outline tc-lewat" href="/eskalasi" aria-label="{{ $jumlahLewat }} tiket lewat batas waktu, buka Terlambat penanganan">{{ $jumlahLewat }} terlambat penanganan</a>@endif
  </span>
</div>

<div class="tc-grid">
  <div class="tc-kiri">
    <section class="fd-card tc-daftar" aria-label="Tiket baru masuk">
      <div class="tc-kepala has-aksi" aria-hidden="true"><span>Tiket</span><span>Status</span><span>Batas respons</span><span></span></div>
      @forelse ($tiket as $item)
        @php $dipilih = $terpilih?->id === $item->id; @endphp
        <article class="tc-baris has-aksi lvl-{{ $item->tingkat_urgensi ?: 'belum' }}{{ $dipilih ? ' is-dipilih' : '' }}" @if ($dipilih) aria-current="true" @endif>
          <div class="tc-utama">
            <a class="tc-judul" href="{{ $tautan(['tiket' => $item->id, 'page' => request()->query('page')]) }}#spkt-detail">{{ $item->ringkasan }}</a>
            <div class="tc-meta"><a class="fd-n" href="/tiket/{{ $item->id }}">{{ $item->nomor }}</a> · {{ ucfirst($item->tingkat_urgensi ?: 'tingkat belum ditetapkan') }} · {{ $item->satuanTujuan->nama }}</div>
          </div>
          <div><span class="fd-sr">Status: </span><span class="tc-st {{ $item->status->kelas() }}">{{ $item->status->label() }}</span></div>
          <div class="tc-sla{{ ($item->sla_batas_at && $menitKe($item->sla_batas_at) < 0) || ($item->dijeda() && $item->lewatBatas()) ? ' is-lewat' : '' }}"><span class="fd-sr">Batas respons: </span>
            @if ($item->sla_batas_at)
              @php $menit = $menitKe($item->sla_batas_at); @endphp
              {{ $menit < 0 ? Zona::durasi($menit, true) : 'sisa '.Zona::durasi($menit) }}<div class="fd-muted">{{ Zona::waktu($item->sla_batas_at, 'd M, H.i') }}</div>@include('partials.bilah-sla', ['tiket' => $item])
            @elseif ($item->dijeda()) {{ $item->labelJeda(true) }}
            @else Belum ditetapkan @endif
          </div>
          <div class="tc-aksi">
            @if (in_array($item->id, $bisaMulai, true) && $item->status->value === 'terkirim')
              <form method="post" action="/spkt/{{ $item->id }}/mulai">@csrf<button type="submit" class="fd-btn fd-btn-primary" aria-label="Mulai penanganan {{ $item->nomor }}">Mulai penanganan</button></form>
            @else
              <a class="fd-btn fd-btn-outline" href="/tiket/{{ $item->id }}" aria-label="Buka tiket {{ $item->nomor }}">Buka tiket</a>
            @endif
          </div>
        </article>
      @empty
        <div class="fd-kosong" role="status">
          @if ($chip)
            <h2>Tidak ada tiket yang cocok</h2>
            <p>Tidak ada tiket baru masuk yang cocok dengan pencarian atau status ini.</p>
            <a class="fd-btn fd-btn-primary" href="/spkt">Hapus semua filter</a>
          @else
            <h2>Tidak ada tiket baru masuk</h2>
            <p>Tiket masuk saat Mabes mengirimnya ke satuan tujuan.</p>
            @if ($pengguna->punyaHak(\App\Enums\Hak::TiketLihat))<a class="fd-btn fd-btn-outline" href="/tiket">Buka daftar tiket</a>@endif
          @endif
        </div>
      @endforelse
    </section>
    <div class="fd-foot"><span>Batas respons {{ $slaJam }} jam sejak tiket dikirim.</span>{{ $tiket->links() }}</div>
    @include('partials.legenda-sla')
  </div>

  <aside class="tc-rel" aria-label="Tiket terpilih">
    @if ($terpilih)
      <section class="fd-card tc-kartu" id="spkt-detail" aria-labelledby="spkt-detail-judul">
        <div class="tc-label"><span class="tc-st {{ $terpilih->status->kelas() }}">{{ $terpilih->status->label() }}</span><span>{{ ucfirst($terpilih->tingkat_urgensi ?: 'tingkat belum ditetapkan') }}</span><a class="fd-n" href="/tiket/{{ $terpilih->id }}">{{ $terpilih->nomor }}</a></div>
        <h2 id="spkt-detail-judul">{{ $terpilih->ringkasan }}</h2>
        <dl class="tc-fakta">
          <div><dt>Satuan tujuan</dt><dd>{{ $terpilih->satuanTujuan->nama }}</dd></div>
          <div><dt>Lokasi (petunjuk awal)</dt><dd>{{ $terpilih->wilayah_teks ?: '—' }}</dd></div>
          <div><dt>Batas respons</dt><dd>{{ $terpilih->sla_batas_at ? Zona::waktu($terpilih->sla_batas_at) : ($terpilih->labelJeda() ?? 'Belum ditetapkan') }}</dd></div>
        </dl>
        @if ($terpilih->rekomendasi_awal)<div class="tc-catatan"><b>Rekomendasi awal:</b> {{ $terpilih->rekomendasi_awal }}</div>@endif
        @if ($terpilih->status->value === 'terkirim' && in_array($terpilih->id, $bisaMulai, true))
          <p class="fd-muted">Mulai penanganan dari tombol di daftar.</p>
        @elseif ($terpilih->status->value === 'terkirim')
          <a class="fd-btn fd-btn-outline" href="/tiket/{{ $terpilih->id }}">Buka tiket</a>
        @else
          <p class="fd-muted">Tiket sudah dalam penanganan. <a href="/tiket/{{ $terpilih->id }}">Buka tiket</a> untuk melihat kemajuannya.</p>
        @endif
      </section>
    @endif
  </aside>
</div>

{{-- WA Center tampil hanya setelah penyedia WhatsApp tersambung (WA_WEBHOOK_RAHASIA terisi); tahap sekarang Mabes ke Polda tanpa WhatsApp (keputusan 29 November 2026). --}}
@if ($waAktif)
<section class="fd-card tc-kartu" id="spkt-wa" aria-labelledby="spkt-wa-judul">
  <div class="tc-wa-baris"><div><h2 id="spkt-wa-judul">WA Center</h2><p class="fd-muted">Laporan WhatsApp dari Polsek yang nomornya terdaftar</p></div><span class="tc-wa-status{{ $waAktif ? ' is-aktif' : '' }}">{{ $waAktif ? 'Penerima aktif' : 'Belum terhubung' }}</span></div>
  @error('nomor_tiket')<p class="tc-galat" role="alert">{{ $message }}</p>@enderror

  <div><h3>Kotak masuk</h3><p class="fd-muted">Pesan terbaru dari nomor terdaftar. Tempelkan ke tiket bila belum terhubung otomatis.</p></div>
  @forelse ($waPesan as $pesan)
    <article class="tc-wa-pesan">
      <div class="tc-wa-baris"><b>{{ $pesan->nomor->satuan->nama }}{{ $pesan->nomor->label ? ' · '.$pesan->nomor->label : '' }}</b><time>{{ Zona::waktu($pesan->diterima_pada, 'd M, H.i') }}</time></div>
      <p>{{ $pesan->isi }}</p>
      @if ($pesan->tiket)
        <span><a href="/tiket/{{ $pesan->tiket->id }}">Tiket {{ $pesan->tiket->nomor }}</a>{{ $pesan->dilekatkan_oleh ? '' : ' · otomatis' }}</span>
      @else
        <form method="post" action="/spkt/wa/pesan/{{ $pesan->id }}/lekatkan" class="tc-form">@csrf
          <input type="text" name="nomor_tiket" required maxlength="60" placeholder="Nomor tiket, mis. EWS-SURABAYA-2026-00001" aria-label="Nomor tiket">
          <button type="submit" class="fd-btn fd-btn-outline">Tempelkan ke tiket</button></form>
      @endif
    </article>
  @empty
    <p class="fd-muted">Belum ada pesan dari nomor terdaftar. Pesan WhatsApp dari Polsek masuk di sini setelah nomornya didaftarkan. @if ($bolehDaftarWa)<a href="#spkt-wa-daftar">Daftarkan nomor WA</a>@else Nomor didaftarkan oleh admin satuan atau Mabes.@endif</p>
  @endforelse

  @if ($bolehDaftarWa)
    <div><h3 id="spkt-wa-daftar">Nomor terdaftar</h3><p class="fd-muted">Hanya pesan dari nomor di daftar ini yang masuk ke kotak masuk.</p></div>
    @foreach ($waNomor as $n)
      <div class="tc-wa-nomor">
        <span><b>{{ $n->satuan->nama }}</b> · +{{ $n->nomor }}{{ $n->label ? ' ('.$n->label.')' : '' }}{{ $n->aktif ? '' : ' · nonaktif' }}</span>
        <form method="post" action="/spkt/wa/nomor/{{ $n->id }}/status">@csrf<button type="submit" class="fd-btn fd-btn-outline">{{ $n->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
      </div>
    @endforeach
    <form method="post" action="/spkt/wa/nomor" class="tc-wa-daftar">@csrf
      <label>Satuan <select name="satuan_id" data-cari="Cari satuan" required aria-invalid="{{ $errors->has('satuan_id') ? 'true' : 'false' }}"><option value="">Pilih satuan</option>@foreach ($satuanWa as $s)<option value="{{ $s->id }}" @selected(old('satuan_id') == $s->id)>{{ $s->nama }}</option>@endforeach</select>@error('satuan_id')<span class="tc-galat-bidang" role="alert">{{ $message }}</span>@enderror</label>
      <label>Nomor WA <input type="text" name="nomor" value="{{ old('nomor') }}" required maxlength="32" placeholder="0812xxxxxxxx" aria-invalid="{{ $errors->has('nomor') ? 'true' : 'false' }}">@error('nomor')<span class="tc-galat-bidang" role="alert">{{ $message }}</span>@enderror</label>
      <label>Label (boleh kosong) <input type="text" name="label" value="{{ old('label') }}" maxlength="80" placeholder="Mis. Piket SPKT" aria-invalid="{{ $errors->has('label') ? 'true' : 'false' }}">@error('label')<span class="tc-galat-bidang" role="alert">{{ $message }}</span>@enderror</label>
      <button type="submit" class="fd-btn fd-btn-primary">Daftarkan nomor</button>
    </form>
  @endif
</section>
@endif
@endsection
