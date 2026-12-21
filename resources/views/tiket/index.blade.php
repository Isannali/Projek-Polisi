@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Tiket')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/tiket-c.css?v={{ filemtime(public_path('assets/css/tiket-c.css')) }}">
@endpush

@section('aksi-kepala')
@if ($bisaLihatTiket)@include('partials.periode-daftar', ['aksi' => '/tiket', 'rk' => \App\Support\PeriodeDaftar::untuk('/tiket', request()->query(), $rentang, $dari, $sampai)])@endif
@endsection

@section('isi')
@use('App\Enums\StatusTiket')
@use('App\Support\Zona')
@php
  $pengguna = auth()->user();
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $jml = fn (StatusTiket ...$kode) => (int) collect($kode)->sum(fn ($k) => $jumlahStatus[$k->value] ?? 0);
  $totalTiket = (int) $jumlahStatus->sum();
  $aktif = $totalTiket - (int) collect(StatusTiket::nilaiSelesai())->sum(fn ($k) => $jumlahStatus[$k] ?? 0);
  // Parameter aktif; satu-satunya sumber untuk pil, chip, dan formulir.
  $param = ['status' => $status, 'q' => $cari, 'satuan' => $satuan?->id, 'tingkat' => $tingkat, 'urut' => $urut !== 'terbaru' ? $urut : null, 'polda' => $wilayahFilter['polda'], 'rentang' => $rentang !== 'semua' ? $rentang : null, 'dari' => $dari, 'sampai' => $sampai];
  $tglTiket = fn (?string $t) => $t ? \Illuminate\Support\Carbon::parse($t)->locale('id')->translatedFormat('j M Y') : '…';
  $teksTanggal = $dari || $sampai ? ($dari === $sampai ? $tglTiket($dari) : $tglTiket($dari).' – '.$tglTiket($sampai)) : null;
  $tautan = fn (array $ubah) => '/tiket?'.http_build_query(array_filter(array_merge($param, $ubah), fn ($nilai) => $nilai !== null && $nilai !== ''));
  // Nama status mengikuti StatusTiket::label().
  $namaStatus = [
    '' => ['Semua', $totalTiket],
    'aktif' => ['Aktif', $aktif], 'baru' => [StatusTiket::Terkirim->label(), $jml(StatusTiket::Baru, StatusTiket::Terkirim)],
    'ditangani' => [StatusTiket::DalamPenanganan->label(), $jml(StatusTiket::DalamPenanganan, StatusTiket::KonfirmasiLapangan, StatusTiket::Dikembalikan)],
    'menunggu_validasi' => [StatusTiket::MenungguValidasi->label(), $jml(StatusTiket::MenungguValidasi)],
    'lewat_sla' => ['Terlambat penanganan', $jumlahLewat], 'tertangani' => [StatusTiket::Tertangani->label(), $jml(StatusTiket::Tertangani)]
  ];
  $pil = collect($namaStatus)->map(fn ($s, $kode) => ['label' => $s[0], 'jumlah' => $s[1], 'url' => $tautan(['status' => $kode]), 'aktif' => ($status ?? '') === (string) $kode, 'merah' => $kode === 'lewat_sla' && $s[1] > 0])->values()->all();
  $opsiUrut = ['terbaru' => 'Terbaru', 'sla' => 'Sisa waktu penanganan terdekat', 'diperbarui' => 'Pembaruan terbaru', 'tingkat' => 'Tingkat tertinggi'];
  $chip = [];
  if ($cari !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$cari.'”', 'hapus' => $tautan(['q' => null])]; }
  if ($status) { $chip[] = ['label' => 'Status', 'nilai' => $namaStatus[$status][0] ?? ucfirst(str_replace('_', ' ', $status)), 'hapus' => $tautan(['status' => null])]; }
  if ($tingkat) { $chip[] = ['label' => 'Level', 'nilai' => implode(', ', array_map('ucfirst', explode(',', $tingkat))), 'hapus' => $tautan(['tingkat' => null])]; }
  if ($satuan) { $chip[] = ['label' => 'Satuan', 'nilai' => $satuan->nama, 'hapus' => $tautan(['satuan' => null])]; }
  if ($wilayahFilter['polda']) { $chip[] = ['label' => 'Polda', 'nilai' => $wilayahFilter['poldaPilihan']->firstWhere('id', $wilayahFilter['polda'])?->nama, 'hapus' => $tautan(['polda' => null])]; }
  if ($teksTanggal) { $chip[] = ['label' => 'Tanggal', 'nilai' => $teksTanggal, 'hapus' => $tautan(['dari' => null, 'sampai' => null])]; }
  elseif ($rentang !== 'semua') { $chip[] = ['label' => 'Rentang', 'nilai' => \App\Support\Rentang::label($rentang), 'hapus' => $tautan(['rentang' => null])]; }
  $jumlahFilter = $wilayahFilter['polda'] ? 1 : 0;
  if ($urut !== 'terbaru') { $chip[] = ['label' => 'Urutan', 'nilai' => $opsiUrut[$urut], 'hapus' => $tautan(['urut' => null])]; }
@endphp

@if (! $bisaLihatTiket)
  @if ($pengguna->punyaHak(\App\Enums\Hak::IsuVerifikasi) || $pengguna->punyaHak(\App\Enums\Hak::TiketBuat))
    @include('tiket._buat-tiket', ['wilayahEws' => null])
  @else
    <section class="fd-card fd-kosong" aria-labelledby="tk-akses">
      <h2 id="tk-akses">Daftar tiket tidak tersedia untuk peran ini</h2>
      <p>Peran Anda tidak memiliki wilayah untuk melihat atau menangani tiket.</p>
    </section>
  @endif
@else
@include('partials.bilah-alat', [
  'aksi' => '/tiket', 'q' => $cari, 'placeholder' => 'Cari nomor tiket atau ringkasan…',
  'urut' => $urut, 'opsiUrut' => $opsiUrut, 'tersembunyi' => ['status' => $status, 'satuan' => $satuan?->id, 'tingkat' => $tingkat, 'rentang' => $param['rentang'], 'dari' => $dari, 'sampai' => $sampai],
  // Periode di kanan atas (partials.periode-daftar); panel Filter hanya Polda, untuk akun yang melihat lebih dari satu Polda.
  ...($wilayahFilter['poldaPilihan']->count() > 1 ? ['filterView' => 'partials.filter-wilayah', 'filterData' => ['prefix' => 'tiket', 'wilayahFilter' => $wilayahFilter], 'jumlahFilter' => $jumlahFilter, 'aturUlang' => $tautan(['polda' => null])] : []),
  // Status di baris atas, level di bawahnya (4 Des 2026).
  'pilView' => 'tiket._pil', 'pilData' => ['pil' => $pil, 'labelPil' => 'Status tiket', 'levelDipilih' => $tingkat ? explode(',', $tingkat) : [], 'tautanLevel' => $tautan, 'paramLevel' => 'tingkat'],
])

<div class="tc-hasil">
  @include('partials.baris-hasil', ['jumlah' => $tiket->total(), 'satuan' => 'tiket', 'keterangan' => 'dalam wilayah Anda · '.($teksTanggal ?? \App\Support\Rentang::keterangan($rentang)).' · urut '.mb_strtolower($opsiUrut[$urut]), 'chip' => $chip, 'hapusSemua' => '/tiket'])
  <span class="tc-hasil-aksi">
    <a class="fd-btn fd-btn-outline" href="/tiket/ekspor.xlsx?{{ http_build_query(array_filter(request()->only(['q', 'satuan', 'status', 'tingkat', 'urut', 'polda', 'rentang', 'dari', 'sampai']), fn ($nilai) => $nilai !== null && $nilai !== '')) }}">Unduh Excel</a>
    {{-- Respon selalu dibuat dari alert yang sudah diverifikasi, jadi tombol ini membuka antrean alert siap respon. --}}
    @if ($pengguna->punyaHak(\App\Enums\Hak::TiketBuat))@alarm<a class="fd-btn fd-btn-primary" href="/alarm?siap_tiket=1">Buat tiket dari sentimen</a>@endalarm @endif
  </span>
</div>

<section class="fd-card tc-daftar" aria-label="Daftar tiket">
  <div class="tc-kepala" aria-hidden="true"><span>Tiket</span><span>Status</span><span>Sisa waktu penanganan</span></div>
  @forelse ($tiket as $item)
    @php
      $tingkatItem = strtolower((string) $item->tingkat_urgensi);
      $lewat = ! $item->status->selesai() && $item->lewatBatas();
      $sisa = $item->sla_batas_at ? (int) abs(now()->diffInMinutes($item->sla_batas_at, false)) : null;
      $sisaLabel = (! $item->status->selesai() && $item->dijeda()) ? $item->labelJeda(true) : ($lewat ? Zona::durasi($sisa, true) : ($item->status->selesai() ? 'Selesai' : ($sisa !== null ? 'sisa '.Zona::durasi($sisa) : 'Belum ditetapkan')));
    @endphp
    <article class="tc-baris tc-baris-klik lvl-{{ $tingkatItem ?: 'belum' }}{{ $item->status->selesai() ? ' is-selesai' : '' }}">
      <div class="tc-gambar-baris"><span class="senlert-category-thumb tc-gambar" aria-hidden="true">@include('partials.category-thumbnail', ['fungsi' => $item->fungsi, 'gambar' => $item->gambarKartu(), 'platform' => $item->platform_sumber])</span><div class="tc-utama">
        <div class="tc-judul-baris"><a class="tc-judul" href="/tiket/{{ $item->id }}">{{ $item->ringkasan }}</a><span class="fd-lvl tc-lvl">{{ $tingkatItem ? mb_strtoupper($tingkatItem) : 'BELUM DITETAPKAN' }}</span></div>
        <div class="tc-meta"><span class="fd-n">{{ $item->nomor }}</span> · {{ $item->satuanTujuan->nama }}@if ($item->alertKini()) · {{ $item->alertKini() }}@endif @if ($item->status === StatusTiket::Baru)<span class="tc-tanda">Belum dikirim</span>@endif</div>
        @if ($item->penerima_count)<div class="tc-meta">{{ $item->penerima_selesai_count >= $item->penerima_count ? 'Sudah diselesaikan penerima' : 'Menunggu '.($item->penerima_count - $item->penerima_selesai_count).' dari '.$item->penerima_count.' penerima menyelesaikan' }}</div>@endif
      </div></div>
      <div><span class="fd-sr">Status: </span><span class="tc-st {{ $item->status->kelas() }}">{{ $item->status->label() }}</span></div>
      <div class="tc-sla{{ $lewat ? ' is-lewat' : '' }}"><span class="fd-sr">Sisa waktu penanganan: </span>{{ $sisaLabel }}@include('partials.bilah-sla', ['tiket' => $item])</div>
    </article>
  @empty
    <div class="fd-kosong" role="status">
      @if ($chip)
        <h2>Tidak ada tiket yang cocok dengan filter ini</h2>
        <p>Coba hapus sebagian filter atau pilih status Semua.</p>
        <a class="fd-btn fd-btn-primary" href="/tiket">Hapus semua filter</a>
      @elseif ($pengguna->punyaHak(\App\Enums\Hak::TiketBuat))
        <h2>Belum ada tiket</h2>
        <p>Tiket dibuat dari peringatan dini yang sudah dikirim.</p>
        @alarm<a class="fd-btn fd-btn-primary" href="/alarm">Pilih sentimen di halaman Sentimen</a>@endalarm
      @else
        <h2>Belum ada tiket dalam wilayah unit Anda</h2>
        <p>Tiket akan muncul setelah Mabes mengirimkannya ke satuan Anda.</p>
      @endif
    </div>
  @endforelse
</section>
<div class="fd-foot">
  <span>Menampilkan {{ $tiket->count() }} dari {{ $angka($tiket->total()) }} tiket</span>
  {{ $tiket->links() }}
</div>
@include('partials.legenda-sla')
@endif
@endsection
