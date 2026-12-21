@extends('layouts.app')

@section('judul', 'Prioritas pimpinan')
@section('gaya-c', '1')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush

@section('isi')
@php
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $opsiStatus = ['baru' => 'Baru', 'terkirim' => 'Terkirim', 'dalam_penanganan' => 'Dalam penanganan', 'konfirmasi_lapangan' => 'Konfirmasi lapangan', 'menunggu_validasi' => 'Menunggu validasi', 'dikembalikan' => 'Dikembalikan'];
  $opsiPrioritas = ['kritis' => 'Kritis', 'tinggi' => 'Tinggi dan kritis', 'lewat_sla' => 'Terlambat penanganan', 'tanpa_pic' => 'Belum ada penanganan'];
  $param = array_filter(['q' => $cari, 'prioritas' => $prioritas, 'status' => $status, 'satuan' => $satuan], fn ($v) => $v !== null && $v !== '');
  $url = fn (array $ubah) => '/dasbor/pimpinan'.(($q = http_build_query(array_filter(array_merge($param, $ubah), fn ($v) => $v !== null && $v !== ''))) ? '?'.$q : '');
  $chip = [];
  if ($cari !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$cari.'”', 'hapus' => $url(['q' => null])]; }
  if ($prioritas) { $chip[] = ['label' => 'Prioritas', 'nilai' => $opsiPrioritas[$prioritas], 'hapus' => $url(['prioritas' => null])]; }
  if ($status) { $chip[] = ['label' => 'Status', 'nilai' => implode(', ', array_map(fn ($s) => $opsiStatus[$s], explode(',', $status))), 'hapus' => $url(['status' => null])]; }
  if ($satuan) { $chip[] = ['label' => 'Satuan', 'nilai' => $satuanPilihan->firstWhere('id', $satuan)?->nama ?? '#'.$satuan, 'hapus' => $url(['satuan' => null])]; }
  $bolehAlarm = auth()->user()->punyaHak(\App\Enums\Hak::MenuAlarm);
  $hariIni = end($tren); $kemarin = prev($tren);
  $baruHariIni = $hariIni['kritis'] + $hariIni['tinggi']; $baruKemarin = $kemarin['kritis'] + $kemarin['tinggi'];
  $puncakTren = max(1, max(array_map(fn ($h) => $h['kritis'] + $h['tinggi'], $tren)));
  $puncakTopik = max(1, (int) $topik->max());
  $nada = ($isuRingkas['kritis'] || $ringkas['lewat_sla']) ? 'merah' : ($isuRingkas['tinggi'] ? 'oranye' : 'hijau');
  $selisih = $baruHariIni - $baruKemarin;
  $alarm = fn (string $q) => $bolehAlarm ? '/alarm?'.$q : null;
@endphp

<section class="fd-card pm-status is-{{ $nada }}" aria-labelledby="pm-status-judul">
  <h2 id="pm-status-judul">Keadaan saat ini</h2>
  {{-- Poin pendek, bukan kalimat panjang (4 Desember 2026). --}}
  <ul class="pm-fakta">
    <li><span>Wilayah terdampak</span>
      @if ($wilayahPrioritas->isEmpty())<b>Tidak ada sentimen Tinggi atau Kritis</b>
      @else<b>{{ $angka($jumlahPolda) }} Polda</b><small>terbanyak {{ $wilayahPrioritas[0]['nama'] }} ({{ $angka($wilayahPrioritas[0]['jumlah']) }})</small>@endif</li>
    <li><span>Sentimen baru hari ini</span><b>{{ $angka($baruHariIni) }}</b>
      <small class="{{ $selisih > 0 ? 'is-naik' : ($selisih < 0 ? 'is-turun' : '') }}">{{ $selisih > 0 ? '▲ '.$angka($selisih) : ($selisih < 0 ? '▼ '.$angka(-$selisih) : 'sama') }} dari kemarin ({{ $angka($baruKemarin) }})</small></li>
    <li><span>Topik terbanyak</span>@if ($topik->isNotEmpty())<b>{{ $topik->keys()->first() }}</b><small>{{ $angka($topik->first()) }} sentimen</small>@else<b>–</b>@endif</li>
    <li><span>Batas respons</span>
      @if ($ringkas['lewat_sla'])<b class="is-merah">{{ $angka($ringkas['lewat_sla']) }} terlambat</b><small>dari {{ $angka($ringkas['total']) }} tiket aktif</small>
      @else<b class="is-hijau">Tepat waktu</b><small>{{ $angka($ringkas['total']) }} tiket aktif</small>@endif</li>
  </ul>
</section>

<div class="pc-putus pm-angka">
  @foreach ([
    ['Sentimen Kritis', $isuRingkas['kritis'], 'semua postingan Kritis yang tercatat', $alarm('level=kritis&verifikasi=semua'), $isuRingkas['kritis'] ? 'is-merah' : 'is-nol'],
    ['Sentimen Tinggi', $isuRingkas['tinggi'], 'perlu dipantau perkembangannya', $alarm('level=tinggi&verifikasi=semua'), $isuRingkas['tinggi'] ? 'is-oranye' : 'is-nol'],
    ['Menunggu verifikasi', $isuRingkas['menunggu'], 'Tinggi atau Kritis belum diperiksa Mabes', $alarm('level=kritis,tinggi&verifikasi=menunggu'), $isuRingkas['menunggu'] ? 'is-oranye' : 'is-nol'],
    ['Tiket aktif', $ringkas['total'], 'sedang ditangani satuan wilayah', '#pm-list-title', 'is-biru'],
    ['Terlambat', $ringkas['lewat_sla'], 'tiket lewat batas respons', $url(['prioritas' => 'lewat_sla']).'#pm-list-title', $ringkas['lewat_sla'] ? 'is-merah' : 'is-nol'],
  ] as [$label, $nilai, $ket, $href, $kelas])
    <{{ $href ? 'a href='.$href : 'div' }} class="fd-card pc-putus-item {{ $kelas }}"><span>{{ $label }}</span><strong>{{ $angka($nilai) }}</strong><small>{{ $ket }}</small></{{ $href ? 'a' : 'div' }}>
  @endforeach
</div>

<div class="pm-dua">
  <section class="fd-card pc-card" aria-labelledby="pm-tren-judul">
    <div class="pc-kepala"><div><h2 id="pm-tren-judul">Sentimen baru 7 hari</h2><p>Jumlah sentimen Tinggi dan Kritis yang muncul per hari.</p></div>
      <div class="pm-legenda"><span><i class="is-kritis"></i>Kritis</span><span><i class="is-tinggi"></i>Tinggi</span></div></div>
    <div class="pm-tren" role="img" aria-label="Sentimen baru per hari: @foreach ($tren as $tgl => $h){{ \Illuminate\Support\Carbon::parse($tgl)->translatedFormat('d M') }} {{ $h['kritis'] }} Kritis {{ $h['tinggi'] }} Tinggi; @endforeach">
      @foreach ($tren as $tgl => $h)
        @php $jml = $h['kritis'] + $h['tinggi']; @endphp
        @php
          $tglTeks = \Illuminate\Support\Carbon::parse($tgl)->translatedFormat('l, d M Y');
          $hrefHari = $bolehAlarm && $jml ? '/alarm?tanggal='.$tgl.'&level=kritis,tinggi&verifikasi=semua' : null;
        @endphp
        <{{ $hrefHari ? 'a href='.$hrefHari : 'div' }} class="pm-tren-kolom{{ $loop->last ? ' is-kini' : '' }}" @if ($hrefHari) aria-label="{{ $tglTeks }}: {{ $h['kritis'] }} Kritis, {{ $h['tinggi'] }} Tinggi. Buka daftar sentimennya" @endif>
          <span class="pm-tren-info" role="tooltip">
            <strong>{{ $tglTeks }}</strong>
            <em><i class="is-kritis"></i>Kritis <b>{{ $h['kritis'] }}</b></em>
            <em><i class="is-tinggi"></i>Tinggi <b>{{ $h['tinggi'] }}</b></em>
            @foreach (array_slice($h['topik'], 0, 3, true) as $namaTopik => $nTopik)<small>{{ $namaTopik }} · {{ $nTopik }}</small>@endforeach
            @if ($hrefHari)<u>Klik untuk melihat sentimennya</u>@elseif (! $jml)<small>Tidak ada sentimen baru</small>@endif
          </span>
          <b>{{ $jml ?: '' }}</b>
          <div class="pm-tren-batang" style="height:{{ round($jml / $puncakTren * 100) }}%">
            @if ($h['kritis'])<i class="is-kritis" style="flex:{{ $h['kritis'] }}"></i>@endif
            @if ($h['tinggi'])<i class="is-tinggi" style="flex:{{ $h['tinggi'] }}"></i>@endif
          </div>
          <span>{{ $loop->last ? 'Hari ini' : \Illuminate\Support\Carbon::parse($tgl)->translatedFormat('d M') }}</span>
        </{{ $hrefHari ? 'a' : 'div' }}>
      @endforeach
    </div>
  </section>

  <section class="fd-card pc-card" aria-labelledby="pm-topik-judul">
    <div class="pc-kepala"><div><h2 id="pm-topik-judul">Topik</h2><p>Sentimen Tinggi dan Kritis menurut topik.</p></div></div>
    @if ($topik->isEmpty())
      <p class="pc-kosong">Belum ada sentimen Tinggi atau Kritis.</p>
    @else
      <ul class="pm-bilah">
        @foreach ($topik as $label => $n)
          @php $hrefTopik = $bolehAlarm && ($kodeTopik[$label] ?? '') !== '' ? '/alarm?topik='.$kodeTopik[$label].'&level=kritis,tinggi&verifikasi=semua' : null; @endphp
          <li>@if ($hrefTopik)<a href="{{ $hrefTopik }}" aria-label="Lihat {{ $angka($n) }} sentimen topik {{ $label }}">@endif<span>{{ $label }}</span><b>{{ $angka($n) }}</b><i style="width:{{ round($n / $puncakTopik * 100) }}%"></i>@if ($hrefTopik)</a>@endif</li>
        @endforeach
      </ul>
    @endif
  </section>
</div>

<div class="pm-dua">
  <section class="fd-card pc-card" aria-labelledby="pm-polda-judul">
    <div class="pc-kepala"><div><h2 id="pm-polda-judul">Polda perlu perhatian</h2><p>Polda dengan sentimen Tinggi dan Kritis terbanyak di atas.</p></div></div>
    @if ($wilayahPrioritas->isEmpty())
      <p class="pc-kosong">Belum ada sentimen Tinggi atau Kritis. Muncul otomatis saat pemantauan tiap jam menemukannya.</p>
    @else
      <table class="pc-tabel">
        <thead><tr><th scope="col">Polda</th><th scope="col" class="num">Tinggi/Kritis</th><th scope="col" class="num">Tiket aktif</th><th scope="col" class="num">Terlambat</th></tr></thead>
        <tbody>
          @foreach ($wilayahPrioritas as $w)
            <tr>
              <th scope="row">@if ($bolehAlarm)<a href="/alarm?wilayah={{ $w['id'] }}&level=kritis,tinggi&verifikasi=semua">{{ $w['nama'] }}</a>@else{{ $w['nama'] }}@endif</th>
              <td class="num" data-label="Tinggi/Kritis">{{ $angka($w['jumlah']) }}</td>
              <td class="num" data-label="Tiket aktif">{{ $angka($w['tiket_aktif']) }}</td>
              <td data-label="Terlambat" class="num {{ $w['terlambat'] ? 'is-merah' : '' }}">{{ $angka($w['terlambat']) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
      @if ($jumlahPolda > $wilayahPrioritas->count())<p class="pc-sub">{{ $angka($jumlahPolda - $wilayahPrioritas->count()) }} Polda lain juga punya sentimen Tinggi atau Kritis.</p>@endif
    @endif
  </section>

  <section class="fd-card pc-card" aria-labelledby="pm-isu-judul">
    <div class="pc-kepala"><div><h2 id="pm-isu-judul">Data teratas</h2><p>Lima sentimen dengan level dan skor tertinggi.</p></div></div>
    @if ($isuTeratas->isEmpty())
      <p class="pc-kosong">Belum ada sentimen Tinggi atau Kritis.</p>
    @else
      <ol class="pc-rank">
        @foreach ($isuTeratas as $item)
          @php $tk = $item->tiket->first(); @endphp
          <li><{{ $bolehAlarm ? 'a href=/alarm?verifikasi='.$item->status_verifikasi->value.'&id='.$item->id : 'div' }} class="pm-isu">
            <span class="pc-level lvl-{{ $item->level->value }}">{{ $item->level->label() }}</span>
            <span class="pc-rank-isi"><b>{{ \Illuminate\Support\Str::limit($item->judul(), 90) }}</b>
              <span>{{ $item->satuanWilayah?->nama ?? 'Semua wilayah' }}@if ($item->topik()) · {{ $item->labelTopik() }}@endif · {{ $tk ? 'Tiket '.$tk->status->label() : $item->status_verifikasi->label() }}</span></span>
          </{{ $bolehAlarm ? 'a' : 'div' }}></li>
        @endforeach
      </ol>
    @endif
  </section>
</div>

@include('partials.bilah-alat', [
  'aksi' => '/dasbor/pimpinan', 'q' => $cari, 'placeholder' => 'Cari nomor atau ringkasan tiket…',
  'jumlahFilter' => count(array_filter([$prioritas, $status, $satuan])),
  'filterView' => 'pimpinan._filter', 'filterData' => compact('prioritas', 'status', 'satuan', 'satuanPilihan', 'opsiStatus', 'opsiPrioritas'),
  'aturUlang' => $url(['prioritas' => null, 'status' => null, 'satuan' => null]),
])
@include('partials.baris-hasil', ['jumlah' => $tiket->total(), 'satuan' => 'tiket', 'keterangan' => 'dari '.$angka($ringkas['total']).' tiket aktif · urut paling mendesak, lalu batas waktu terdekat', 'chip' => $chip, 'hapusSemua' => '/dasbor/pimpinan'])

<section class="fd-card pc-card" aria-labelledby="pm-list-title">
  <div class="pc-kepala">
    <div><h2 id="pm-list-title">Daftar prioritas</h2><p>Tiket yang perlu didahulukan, sesuai saringan di atas.</p></div>
    <a class="fd-btn-outline" href="/tiket">Buka semua tiket</a>
  </div>
  <table class="pc-tabel">
    <thead><tr><th scope="col">Tiket</th><th scope="col">Prioritas &amp; status</th><th scope="col">Satuan</th><th scope="col">Wilayah</th><th scope="col">Batas respons</th></tr></thead>
    <tbody>
    @forelse ($tiket as $item)
      @php($terlambat = $item->sla_batas_at && $item->sla_batas_at->isPast())
      <tr>
        <th scope="row"><a class="fd-n" href="/tiket/{{ $item->id }}">{{ $item->nomor }}</a><span class="pc-sub">{{ \Illuminate\Support\Str::limit($item->ringkasan, 100) }}</span></th>
        <td data-label="Prioritas &amp; status"><span class="pc-level lvl-{{ $item->tingkat_urgensi }}">{{ ucfirst($item->tingkat_urgensi) }}</span> {{ $item->status->label() }}@if ($item->alertKini())<span class="pc-sub">{{ $item->alertKini() }}</span>@endif</td>
        <td data-label="Satuan">{{ $item->satuanTujuan?->nama ?? 'Satuan tidak tersedia' }}</td>
        <td data-label="Wilayah">{{ $item->wilayah_teks ?: '—' }}</td>
        <td data-label="Batas respons" class="{{ $terlambat ? 'is-merah' : '' }}">{{ $item->sla_batas_at?->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y, H:i') ?? 'Belum ditetapkan' }}@if ($terlambat)<span class="pc-sub is-merah">Sudah lewat batas</span>@endif</td>
      </tr>
    @empty
      <tr><td colspan="5" class="pc-kosong">@if ($ringkas['total'] === 0) Belum ada tiket aktif dalam wilayah Anda. Tiket masuk setelah Mabes mengirim sentimen ke satuan Anda.@else Tidak ada tiket yang cocok dengan filter ini. <a href="/dasbor/pimpinan">Hapus semua filter</a>@endif</td></tr>
    @endforelse
    </tbody>
  </table>
  @if ($tiket->hasPages())<nav aria-label="Halaman daftar prioritas">{{ $tiket->links() }}</nav>@endif
</section>
@endsection
