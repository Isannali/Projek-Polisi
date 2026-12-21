@extends('layouts.app')
@section('galat-lokal', '1')

@section('gaya-c', '1')
@section('judul', ['kredit' => 'Kredit', 'data' => 'Data masuk'][$bagian] ?? 'Pengambilan data')
@section('petunjuk', ['kredit' => 'Pemakaian kredit pengambilan data bulan ini.', 'data' => 'Jumlah konten yang masuk per hari dan per platform.'][$bagian] ?? 'Jadwal, status sumber, dan pengambilan manual.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
@include('partials.pengambilan-basi')
@php
  $namaPlatform = [
    'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'facebook_group' => 'Facebook grup',
    'threads' => 'Threads', 'x' => 'X', 'youtube' => 'YouTube', 'media_online' => 'Media online',
  ];
  $terakhirTeks = $terakhirWaktu ? \App\Support\Zona::waktu($terakhirWaktu) : null;
  $siklusTerakhirTeks = $siklusTerakhir ? \App\Support\Zona::waktu($siklusTerakhir) : null;
  $totalTren = array_sum($tren);
  $rataTren = (int) round($totalTren / max(1, count($tren)));
  $totalPlatform = max(1, $totalPlatform);
@endphp

{{-- Sistem › Pengambilan data: semua urusan pengambilan di satu tempat (4 Des 2026), dulu tersebar di Pengaturan, Master Data, dan Parameter. --}}
<div class="pg-pengaturan adc-rapat">
  {{-- Dipecah jadi tiga tab (4 Des 2026): status pengambilan, kredit, dan data masuk; dulu sebelas bagian di satu halaman. --}}
  @if ($bagian === 'kredit')
  {{-- Rincian pemakaian dan isian Batas kredit disembunyikan dari halaman ini (4 Des 2026, permintaan pengguna); nilai batas yang tersimpan tetap berlaku. --}}
  @if ($superAdmin)
    @include('pengaturan.apify')
  @else
    <p class="callout info" role="note">Pemakaian kredit hanya tampil untuk Super Admin.</p>
  @endif
  @elseif ($bagian === 'data')
  @php
    // Konten satu hari (WIB) dibuka di Daftar sumber data, yang menyaring menurut waktu ambil.
    $bolehDaftar = auth()->user()->punyaHak(\App\Enums\Hak::MenuIsu);
    $daftarHari = fn (string $tgl, ?string $plat = null) => '/isu?'.http_build_query(array_filter(['dari' => $tgl.'T00:00', 'sampai' => $tgl.'T23:59', 'platform' => $plat]));
    $labelHari = fn (string $tgl) => \Illuminate\Support\Carbon::parse($tgl)->locale('id')->translatedFormat('l, j M Y');
  @endphp
  <div class="pg-split pg-anchor" id="pg-data">
    <section class="card panel" aria-labelledby="pg-masuk-judul">
      <div class="panel-head">
        <div>
          <h3 id="pg-masuk-judul">Data masuk 7 hari</h3>
          <div class="sub">Konten yang diambil per hari</div>
        </div>
        <span class="sub">total {{ number_format($totalTren, 0, ',', '.') }} · rata-rata {{ number_format($rataTren, 0, ',', '.') }}/hari</span>
      </div>
      <div class="pg-chart">
        <div class="pg-cols seven">
          @foreach ($tren as $tanggal => $jumlah)
            @php $hrefHari = $bolehDaftar && $jumlah ? $daftarHari($tanggal) : null; @endphp
            <{{ $hrefHari ? 'a href='.$hrefHari : 'div' }} class="pg-col" @if ($hrefHari) aria-label="{{ $labelHari($tanggal) }}: {{ number_format($jumlah, 0, ',', '.') }} konten. Lihat kontennya" @endif>
              <span class="pg-info" role="tooltip">
                <b>{{ $labelHari($tanggal) }}</b>
                @forelse ($trenPlatform[$tanggal] ?? [] as $kodeP => $nP)
                  <span><em>{{ $namaPlatform[$kodeP] ?? $kodeP }}</em>{{ number_format($nP, 0, ',', '.') }}</span>
                @empty
                  <small>Tidak ada konten masuk</small>
                @endforelse
                @if ($hrefHari)<small class="pg-info-klik">Klik untuk melihat kontennya</small>@endif
              </span>
              <span class="n">{{ number_format($jumlah, 0, ',', '.') }}</span>
              <i style="--h: {{ $jumlah / $maksTren * 85 }}%; --c: {{ $loop->last ? '#2563EB' : '#94A3B8' }}"></i>
            </{{ $hrefHari ? 'a' : 'div' }}>
          @endforeach
        </div>
        <div class="pg-xlabels seven" aria-hidden="true">
          @foreach ($tren as $tanggal => $jumlah)
            <div><b>{{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->isoFormat('D MMM') }}</b></div>
          @endforeach
        </div>
      </div>
      @if ($totalTren === 0)
        <p class="pg-empty">Tidak ada konten masuk dalam 7 hari terakhir.@if ($terakhirTeks) Data terakhir: {{ $terakhirTeks }}.@endif</p>
      @endif
    </section>

    <section class="card panel" aria-labelledby="pg-platform-judul">
      <div class="panel-head">
        <div>
          <h3 id="pg-platform-judul">Porsi tiap platform</h3>
          <div class="sub">Dari seluruh konten yang tersimpan</div>
        </div>
      </div>
      @if ($platform->isEmpty())
        <p class="pg-empty">Belum ada konten tersimpan.</p>
      @else
        <div class="pg-share">
          @foreach ($platform as $kode => $jumlah)
            @php $hrefP = isset($namaPlatform[$kode]) ? '/platform/'.($kode === 'facebook_group' ? 'facebook' : $kode) : null; @endphp
            <{{ $hrefP ? 'a href='.$hrefP : 'div' }} class="it" title="{{ $namaPlatform[$kode] ?? $kode }}: {{ number_format($jumlah, 0, ',', '.') }} konten tersimpan{{ $hrefP ? '. Klik untuk membuka halaman platform ini' : '' }}">
              <span class="pg-nama">{{ $namaPlatform[$kode] ?? $kode }}</span>
              <div class="pg-track"><i style="width: {{ $jumlah / $totalPlatform * 100 }}%"></i></div>
              <b>{{ round($jumlah / $totalPlatform * 100) }}%<small>{{ number_format($jumlah, 0, ',', '.') }}</small></b>
            </{{ $hrefP ? 'a' : 'div' }}>
          @endforeach
        </div>
      @endif
    </section>
  </div>
  <div class="pg-anchor">
    <section class="card panel" aria-labelledby="pg-riwayat-judul">
      <div class="panel-head">
        <div>
          <h3 id="pg-riwayat-judul">Konten tersimpan</h3>
          <div class="sub">7 hari terakhir menurut tanggal postingan (WIB)</div>
        </div>
      </div>
      <div class="table-wrap">
        <table class="tix pg-tbl">
          <thead>
            <tr>
              <th scope="col">Tanggal</th>
              <th scope="col" class="num">Data masuk</th>
              <th scope="col" class="num">Platform aktif</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($siklus as $baris)
              <tr @if ($bolehDaftar) class="pg-baris-klik" @endif>
                <td>@if ($bolehDaftar)<a href="{{ $daftarHari($baris['kunci']) }}">{{ $baris['tanggal'] }}</a>@else{{ $baris['tanggal'] }}@endif</td>
                <td class="num">{{ number_format($baris['data'], 0, ',', '.') }}</td>
                <td class="num">{{ $baris['platform'] }}</td>
              </tr>
            @empty
              <tr><td colspan="3">Belum ada postingan dalam 7 hari terakhir.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </section>
  </div>
  @else
  <div class="pg-anchor" id="pg-scraping">
    <section class="card panel card-accent" aria-labelledby="pg-ambil-judul">
      <div class="panel-head">
        <div>
          <h3 id="pg-ambil-judul">Pengambilan konten</h3>
          <div class="sub">Jadwal dan status pengambilan konten {{ ($wilayahAmbil = app(\App\Services\Konfigurasi\ParameterService::class)->wilayahPengambilan()) === null ? 'seluruh Indonesia' : count($wilayahAmbil).' wilayah Polda' }}.</div>
        </div>
      </div>
      <dl class="pg-info">
        @if ($bolehKendali && $jadwalApifyProduksi)
        <div class="pg-info-row"><dt>Jadwal sekarang</dt><dd>Setiap {{ $intervalApify }} jam, pada menit ke-15 WIB.</dd></div>
        @endif
        @if ($jadwalApifyProduksi)
          <div class="pg-info-row"><dt>Yang berjalan</dt><dd>{{ $irama24Jam['total'] }} putaran dalam 24 jam terakhir ({{ $irama24Jam['berhasil'] }} berhasil)@if ($irama24Jam['total'] < intdiv(1440, $intervalMenitApify) / 2), jauh di bawah jadwal @endif</dd></div>
        @endif
        @if ($superAdmin && $statusAi && ! $statusAi['aktif'])
          <div class="pg-info-row"><dt>Penilaian Autonomus</dt><dd><span class="callout warn">Penilaian Autonomus tidak aktif saat pengambilan: {{ $statusAi['alasan'] }}.</span></dd></div>
        @endif
        <div class="pg-info-row"><dt>Pengambilan berhasil terakhir</dt><dd>{{ $siklusTerakhirTeks ?? 'Belum tercatat' }}</dd></div>
        <div class="pg-info-row"><dt>Postingan terbaru</dt><dd>{{ $terakhirTeks ?? 'Belum ada data' }}</dd></div>
      </dl>
      @if ($jadwalApifyProduksi && $superAdmin)
        <form method="post" action="{{ route('pengaturan.jadwal-apify') }}" class="pg-profile-form">
          @csrf
          <label for="interval-apify">Ambil data tiap berapa jam</label>
          <select id="interval-apify" name="interval_jam" required>
            @for ($jam = $minimumIntervalApify; $jam <= 24; $jam++)
              <option value="{{ $jam }}" @selected((int) old('interval_jam', $intervalApify) === $jam)>{{ $jam }} jam</option>
            @endfor
          </select>
          @error('interval_jam')<div class="adc-galat" role="alert">{{ $message }}</div>@enderror
          <div class="adc-bantu">Berlaku untuk semua platform. Paling cepat tiap {{ $minimumIntervalApify }} jam. Pemakaian dibatasi oleh batas kredit bulanan.</div>
          <button class="fd-btn fd-btn-primary" type="submit">Simpan jadwal</button>
        </form>
      @endif
    </section>

  </div>
  @include('pengaturan.ambil-manual')
  @if ($bolehKendali)
    @include('pengaturan.sumber')
  @endif
  @include('admin._parameter-grup', ['kodeGrup' => ['ambil']])
  @endif
</div>
@endsection
