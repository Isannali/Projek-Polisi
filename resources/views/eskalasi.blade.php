@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Terlambat penanganan')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/tiket-c.css?v={{ filemtime(public_path('assets/css/tiket-c.css')) }}">
@endpush

@section('isi')
@use('App\Support\Zona')
@php
  $jenisLabel = ['pengingat_15m' => 'Pengingat otomatis ke piket SPKT', 'ingatkan_pic' => 'Piket SPKT diingatkan', 'eskalasikan' => 'Tiket dieskalasi', 'perpanjang_sla' => 'Batas waktu diperpanjang 1 jam', 'ambil_alih' => 'Ditandai diambil alih Mabes', 'polda' => 'Masuk daftar eskalasi Polda', 'mabes' => 'Masuk eskalasi Mabes'];
  $aksiTindakan = [
    ['nilai' => 'eskalasikan', 'judul' => 'Eskalasikan', 'deskripsi' => 'Naikkan tiket ke daftar eskalasi Polda atau Mabes.', 'tombol' => 'Eskalasikan', 'gaya' => 'fd-btn-primary'],
    ['nilai' => 'ingatkan-pic', 'judul' => 'Ingatkan piket SPKT', 'deskripsi' => 'Kirim pengingat ke piket SPKT satuan tujuan.', 'tombol' => 'Kirim pengingat', 'gaya' => 'fd-btn-outline'],
    ['nilai' => 'perpanjang-sla', 'judul' => 'Perpanjang batas penanganan 1 jam', 'deskripsi' => 'Tambah 1 jam dengan alasan tertulis.', 'tombol' => 'Perpanjang 1 jam', 'gaya' => 'fd-btn-outline'],
  ];
  if ($bolehAmbilAlih) $aksiTindakan[] = ['nilai' => 'ambil-alih', 'judul' => 'Tandai diambil alih', 'deskripsi' => 'Mencatat bahwa Mabes mengambil alih dan memberi tahu satuan. Status tiket tidak berubah.', 'tombol' => 'Tandai diambil alih', 'gaya' => 'fd-btn-bahaya'];
  $lewatMenit = $terpilih ? max(0, (int) $terpilih->sla_batas_at->diffInMinutes($sekarang)) : 0;
  $sampaiMabes = $terpilih && $terpilih->sla_batas_at->lt($batasDuaSla);
  $jam = fn ($waktu) => $waktu?->timezone(Zona::nama())->locale('id')->translatedFormat('H.i') ?? '—';
  $tautan = fn (array $ubah) => '/eskalasi'.(($p = http_build_query(array_filter(array_merge(['q' => $cari], $ubah), fn ($nilai) => $nilai !== null && $nilai !== ''))) ? '?'.$p : '');
  $chip = [];
  if ($cari !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$cari.'”', 'hapus' => $tautan(['q' => null])]; }
@endphp

@if ($errors->has('aksi') || $errors->has('alasan'))<div class="tc-galat" role="alert">{{ $errors->first('aksi') ?: $errors->first('alasan') }}</div>@endif

@include('partials.bilah-alat', [
  'aksi' => '/eskalasi', 'q' => $cari, 'placeholder' => 'Cari nomor tiket atau ringkasan…',
])

<div class="tc-hasil">
  @include('partials.baris-hasil', ['jumlah' => $tiket->total(), 'satuan' => 'tiket', 'keterangan' => 'terlambat · paling lama dulu', 'chip' => $chip, 'hapusSemua' => '/eskalasi'])
</div>

@if ($terpilih)
<div class="tc-grid es-grid">
  <section class="fd-card tc-daftar" aria-label="Tiket terlambat penanganan">
    <div class="tc-kepala has-aksi" aria-hidden="true"><span>Tiket</span><span>Status</span><span>Terlambat penanganan</span><span></span></div>
    @forelse ($tiket as $item)
      @php
        $dipilih = $terpilih->id === $item->id;
        $pilih = $tautan(['tiket' => $item->id, 'page' => request()->query('page')]).'#'.($bolehEskalasi ? 'es-tindakan' : 'es-terpilih');
      @endphp
      <article class="tc-baris has-aksi lvl-{{ $item->tingkat_urgensi ?: 'belum' }}{{ $dipilih ? ' is-dipilih' : '' }}" @if ($dipilih) aria-current="true" @endif>
        <div class="tc-utama">
          <a class="tc-judul" href="{{ $pilih }}">{{ $item->ringkasan }}</a>
          <div class="tc-meta"><span class="fd-n">{{ $item->nomor }}</span> · {{ ucfirst($item->tingkat_urgensi ?: 'tingkat belum ditetapkan') }} · {{ $item->satuanTujuan->nama }}</div>
        </div>
        <div><span class="fd-sr">Status: </span><span class="tc-st {{ $item->status->kelas() }}">{{ $item->status->label() }}</span></div>
        <div class="tc-sla is-lewat"><span class="fd-sr">Terlambat penanganan: </span>{{ Zona::durasi(max(0, (int) $item->sla_batas_at->diffInMinutes($sekarang))) }}</div>
        <div class="tc-aksi">@if ($dipilih)<span class="fd-btn fd-btn-outline" aria-hidden="true">Sedang dipilih</span>@else<a class="fd-btn fd-btn-outline" href="{{ $pilih }}" aria-label="Pilih tiket {{ $item->nomor }}">Pilih</a>@endif</div>
      </article>
    @empty
      <div class="fd-kosong" role="status">
        <h2>Tidak ada tiket yang cocok</h2>
        <p>Tidak ada tiket terlambat penanganan yang cocok dengan pencarian atau tingkat eskalasi ini.</p>
        <a class="fd-btn fd-btn-primary" href="/eskalasi">Hapus semua filter</a>
      </div>
    @endforelse
    @if ($tiket->hasPages())<div class="fd-foot tc-daftar-kaki">{{ $tiket->links() }}</div>@endif
  </section>

  <aside class="tc-rel" aria-label="Tiket terpilih">
    <section class="fd-card tc-kartu" id="es-terpilih" aria-labelledby="es-terpilih-judul">
      <div class="tc-label"><a class="fd-n" href="/tiket/{{ $terpilih->id }}">{{ $terpilih->nomor }}</a></div>
      <h2 id="es-terpilih-judul">{{ $terpilih->status->value === 'terkirim' ? 'Tugas belum diterima '.$terpilih->satuanTujuan->nama : 'Tiket melewati batas respons' }}</h2>
      <p>{{ $terpilih->ringkasan }} · batas respons {{ Zona::waktu($terpilih->sla_batas_at, 'd M, H.i') }}</p>
      <div><span class="fd-muted">Lewat batas</span><div class="tc-jam">{{ Zona::durasi($lewatMenit) }}</div></div>
      <a class="fd-btn fd-btn-outline" href="/tiket/{{ $terpilih->id }}">Buka tiket</a>
    </section>

    @if ($bolehEskalasi)
    <section class="fd-card tc-kartu" aria-labelledby="es-tindakan">
      <div><h2 id="es-tindakan">Tindakan sekarang</h2><p class="fd-muted">Pilih tindakan untuk tiket yang terlambat ini.</p></div>
      @foreach ($aksiTindakan as $aksi)
        <form method="post" action="/eskalasi/{{ $terpilih->id }}/{{ $aksi['nilai'] }}" class="tc-form" @if (in_array($aksi['nilai'], ['eskalasikan', 'ambil-alih'], true)) onsubmit="return confirm({{ \Illuminate\Support\Js::from($aksi['tombol'].' tiket ini? Tindakan tidak bisa dibatalkan.') }})" @endif>
          @csrf
          <b>{{ $aksi['judul'] }}</b><span>{{ $aksi['deskripsi'] }}</span>
          @if ($aksi['nilai'] === 'perpanjang-sla')<label class="fd-sr" for="esAlasan">Alasan memperpanjang batas penanganan</label><input id="esAlasan" name="alasan" maxlength="300" autocomplete="off" required placeholder="Alasan wajib diisi">@endif
          @php($sudahJalan = in_array($aksi['nilai'], ['eskalasikan', 'ambil-alih'], true) && $riwayat->contains('jenis', str_replace('-', '_', $aksi['nilai'])))
          <button class="fd-btn {{ $aksi['gaya'] }}" type="submit" @disabled($sudahJalan)>{{ $sudahJalan ? 'Sudah dijalankan' : $aksi['tombol'] }}</button>
        </form>
      @endforeach
    </section>
    @endif

    <section class="fd-card tc-kartu" aria-labelledby="es-tangga">
      <div><h2 id="es-tangga">Urutan eskalasi</h2><p class="fd-muted">Tahap yang sudah dan akan dilewati tiket ini.</p></div>
      <ol class="tc-tangga">
        <li class="{{ $terpilih->status->value === 'terkirim' ? 'current' : 'done' }}"><time>{{ $jam($terpilih->created_at) }}</time><i></i><div><b>Tiket dikirim ke {{ $terpilih->satuanTujuan->nama }}</b><span>{{ $terpilih->status->value === 'terkirim' ? 'Belum diterima satuan tujuan.' : 'Tiket sudah masuk ke tahap penanganan.' }}</span></div></li>
        <li class="{{ $sampaiMabes ? 'done' : 'current' }}"><time>{{ $jam($terpilih->sla_batas_at) }}</time><i></i><div><b>Batas respons terlewati</b><span>Tiket masuk daftar eskalasi setelah lewat batas respons {{ $sla }} jam.</span></div></li>
        <li class="{{ $sampaiMabes ? 'current' : 'pending' }}"><time>{{ $sampaiMabes ? $jam($terpilih->sla_batas_at->copy()->addHours($sla)) : '—' }}</time><i></i><div><b>Batas eskalasi Mabes</b><span>{{ $sampaiMabes ? 'Terlambat dua kali batas penanganan.' : 'Berlaku jika lewat 2× batas penanganan ('.$sla * 2 .' jam).' }}</span></div></li>
      </ol>
      <div><h3>Riwayat tindakan</h3><p class="fd-muted">Tindakan eskalasi yang sudah dijalankan pada tiket ini.</p></div>
      <div class="tc-riwayat">
        @forelse ($riwayat as $catat)
          <div><time>{{ Zona::waktu($catat->waktu, 'd M, H.i') }}</time>{{ $jenisLabel[$catat->jenis] ?? ucfirst(str_replace('_', ' ', $catat->jenis)) }}@if ($catat->catatan) · {{ $catat->catatan }}@endif</div>
        @empty<p class="fd-muted">Belum ada tindakan eskalasi tercatat.</p>@endforelse
      </div>
    </section>
    @include('partials.eskalasi-akan')
  </aside>
</div>
@else
  <section class="fd-card fd-kosong" role="status">
    <h2>Tidak ada tiket yang terlambat ditangani</h2>
    <p>Batas penanganan {{ $sla }} jam sejak tiket dikirim.</p>
    @if ($tiketTerdekat)<p>Paling dekat ke batas: <a href="/tiket/{{ $tiketTerdekat->id }}">{{ $tiketTerdekat->nomor }}</a> · {{ $tiketTerdekat->satuanTujuan?->nama }} · {{ $tiketTerdekat->sla_batas_at->timezone(Zona::nama())->locale('id')->translatedFormat('d M, H.i') }} {{ Zona::label() }}.</p>@endif
  </section>
@endif

@unless ($terpilih)
<div class="tc-bawah">
  @include('partials.eskalasi-akan')
</div>
@endunless
@endsection
