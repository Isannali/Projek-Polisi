@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Indeks Kinerja')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/evaluasi-c.css?v={{ filemtime(public_path('assets/css/evaluasi-c.css')) }}">
@endpush

@section('isi')
@php
  // Batas "tanpa respons" mengikuti baris terakhir tabel poin (Sistem › Poin & respon).
  $batasDiam = intdiv(\App\Services\Tiket\PoinRespons::batasPenaltiDetik(), 60);
  $teksDiam = $batasDiam % 60 ? $batasDiam.' menit' : intdiv($batasDiam, 60).' jam';
@endphp
@php
  $maksStatus = max(1, (int) collect($ringkas['tiket']['per_status'])->max());
  $maksPoin = max(1, (float) ($papan->max('poin') ?? 0));
  $maksSebaran = max(1, (int) collect($sebaran)->max('jumlah'));
  $warnaSebaran = ['var(--green-500)', 'var(--blue-500)', 'var(--amber-500)', 'var(--red-500)', 'var(--red-600)'];
  $warnaStatus = [
    'terkirim' => 'var(--st-sent)',
    'dalam_penanganan' => 'var(--st-work)',
    'konfirmasi_lapangan' => 'var(--st-work)',
    'menunggu_validasi' => 'var(--st-check)',
    'tertangani' => 'var(--st-done)',
    'dikembalikan' => 'var(--st-late)',
  ];
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $bertanda = fn (int $n) => $n < 0 ? '−'.abs($n) : (string) $n;
  $fmtMenit = fn (int $m) => $m >= 60 && $m % 60 === 0 ? ($m / 60).' jam' : $m.' menit';
  $persenSelesai = $kpi['ditutup'] > 0 ? round($kpi['selesaiSatuJam'] / $kpi['ditutup'] * 100) : null;
  $selisih = fn (?int $lalu, ?int $ini) => ($lalu && $ini !== null) ? round(($ini - $lalu) / $lalu * 100) : null;
  $selisihTiket = $selisih($perbandingan['tiket']['lalu'], $perbandingan['tiket']['ini']);
  $selisihDurasi = $selisih($perbandingan['durasi']['lalu'], $perbandingan['durasi']['ini']);

  // Batas hari KPI selalu WIB (lihat App\Support\Zona).
  $hariIniWib = now('Asia/Jakarta')->startOfDay();
  $pintasan = [
      'Hari ini' => [$hariIniWib->copy(), $hariIniWib->copy()],
      'Minggu ini' => [$hariIniWib->copy()->startOfWeek(\Carbon\Carbon::MONDAY), $hariIniWib->copy()->endOfWeek(\Carbon\Carbon::SUNDAY)],
      'Bulan ini' => [$hariIniWib->copy()->startOfMonth(), $hariIniWib->copy()->endOfMonth()],
  ];
  $rentangKhusus = ! collect($pintasan)->contains(fn ($p) => $dariParam === $p[0]->toDateString() && $sampaiParam === $p[1]->toDateString());
  $chip = [];
  // Periode tidak dijadikan chip: sudah terlihat di pil periode dan judul hasil, chip kedua hanya mengulang.
  if ($level === 'polres' && $poldaId && $banyakPolda) { $chip[] = ['label' => 'Polda', 'nilai' => $poldaNama, 'hapus' => request()->fullUrlWithQuery(['level' => 'polda', 'polda' => null, 'aktif' => null])]; }
@endphp

<section class="fd-toolbar fd-card ev-bilah" aria-label="Pilih periode indeks kinerja">
  <div class="ev-bilah-baris">
    <nav class="fd-pills" aria-label="Periode">
      @foreach ($pintasan as $labelPintasan => [$awalPintasan, $akhirPintasan])
        @php $aktifPintasan = $dariParam === $awalPintasan->toDateString() && $sampaiParam === $akhirPintasan->toDateString(); @endphp
        <a class="fd-pill{{ $aktifPintasan ? ' is-aktif' : '' }}" href="{{ request()->fullUrlWithQuery(['dari' => $awalPintasan->toDateString(), 'sampai' => $akhirPintasan->toDateString(), 'bulan' => null]) }}" @if ($aktifPintasan) aria-current="true" @endif>{{ $labelPintasan }}</a>
      @endforeach
      <button type="button" id="pgRentangTombol" class="fd-pill{{ $rentangKhusus ? ' is-aktif' : '' }}" aria-haspopup="dialog" aria-controls="pgRentangDialog">{{ $rentangKhusus ? $bulanIni : 'Pilih tanggal' }}</button>
    </nav>
    {{-- Unduhan mengikuti layar: periode, tingkat, dan peringkat yang sedang dilihat. Laporan bulanan nasional ada di halaman Laporan. --}}
    <a class="fd-btn fd-btn-outline ev-bilah-kanan" href="{{ request()->fullUrlWithQuery(['unduh' => 'pdf']) }}"><svg class="icon" aria-hidden="true" width="16" height="16"><use href="#ic-doc"/></svg>Unduh rekap kinerja</a>
  </div>
  {{-- Rentang khusus dipilih di pop-up supaya bilah periode tetap satu baris. --}}
  <dialog id="pgRentangDialog" class="ev-rentang-dialog" aria-labelledby="pgRentangJudul">
  <form method="get" action="/kpi" id="pgRentang" class="ev-rentang" aria-labelledby="pgRentangJudul" data-buka="{{ $rentangKhusus ? 1 : 0 }}">
    <h3 id="pgRentangJudul">Pilih tanggal</h3>
    <p class="ev-rentang-sub">Pilih tanggal awal dan akhir periode yang ingin dilihat.</p>
    <input type="hidden" name="level" value="{{ $level }}">
    @if ($poldaId)<input type="hidden" name="polda" value="{{ $poldaId }}">@endif
    <label>Dari <input id="pgDari" type="date" name="dari" value="{{ $dariParam }}" required></label>
    <label>Sampai <input id="pgSampai" type="date" name="sampai" value="{{ $sampaiParam }}" required></label>
    <div class="ev-rentang-aksi"><button type="button" class="fd-btn fd-btn-outline" data-tutup>Batal</button><button type="submit" class="fd-btn fd-btn-primary">Terapkan</button></div>
  </form>
  </dialog>
</section>

@include('partials.baris-hasil', [
  'jumlah' => $level === 'polres' && $poldaId ? $papan->where('id', '!=', $poldaId)->count() : $papan->where('jenis', '!=', 'mabes')->count(), 'satuan' => $levelLabel,
  'keterangan' => 'dalam peringkat · '.preg_replace('/(\p{L}) (\d{4})/u', "$1\u{00A0}$2", $bulanIni).($periodeOtomatis ? ' (bulan ini belum ada tiket ditutup, jadi memakai bulan lengkap terakhir)' : ''),
  'chip' => $chip, 'hapusSemua' => '/kpi',
])

{{-- Tiap kartu membuka rincian angkanya di halaman ini (4 Desember 2026). --}}
<section class="ev-angka" aria-label="Angka utama">
  <a class="fd-card ev-angka-kartu" href="#leaderboard">
    <span class="ev-angka-l">Tiket ditutup</span>
    <b class="fd-n">{{ $angka($kpi['ditutup']) }}</b>
    <span class="ev-angka-sub">Ditutup pada {{ $bulanIni }}, dalam wilayah Anda</span>
  </a>
  <a class="fd-card ev-angka-kartu" href="#pg-kpi-durasi">
    <span class="ev-angka-l">Selesai paling lama 1 jam</span>
    <b class="fd-n">{{ $persenSelesai ?? '—' }}@if ($persenSelesai !== null)<small>%</small>@endif</b>
    <span class="ev-angka-sub">{{ $angka($kpi['selesaiSatuJam']) }} dari {{ $angka($kpi['ditutup']) }} tiket ditutup</span>
  </a>
  <a class="fd-card ev-angka-kartu" href="#pg-kpi-durasi">
    <span class="ev-angka-l">Rata-rata lama penanganan</span>
    <b class="fd-n">{{ \App\Support\Zona::durasi($kpi['rataDurasi'] !== null ? (int) round($kpi['rataDurasi']) : null) }}</b>
    <span class="ev-angka-sub">Dari ditugaskan sampai diajukan</span>
  </a>
  <a class="fd-card ev-angka-kartu" href="#aturan-poin">
    <span class="ev-angka-l">Total poin</span>
    <b class="fd-n">{{ $kpi['ditutup'] + $kpi['diam'] > 0 ? $angka($kpi['poinTotal']) : '—' }}</b>
    <span class="ev-angka-sub">{{ $kpi['ditutup'] + $kpi['diam'] > 0 ? 'Rata-rata '.number_format($kpi['poinRata'], 2, ',', '.').' per tiket'.($kpi['diam'] ? ' (termasuk '.$angka($kpi['diam']).' tanpa respons)' : '') : 'Belum ada tiket ditutup' }} · lihat aturan</span>
  </a>
</section>

<section class="fd-card ev-kartu" id="leaderboard" aria-labelledby="pg-kpi-papan">
  <div class="ev-kepala">
    <h2 id="pg-kpi-papan">{{ $level === 'polda' ? 'Peringkat Polda' : 'Peringkat Polres'.($poldaNama ? ' · '.$poldaNama : '') }}</h2>
    @if ($level === 'polres' && $poldaId && $banyakPolda)
      <a class="fd-link" href="{{ request()->fullUrlWithQuery(['level' => 'polda', 'polda' => null, 'aktif' => null]) }}#leaderboard">← Semua Polda</a>
    @endif
  </div>
  <p class="ev-sub ev-sub-aksi">
    {{-- Rumus dan rinciannya ada di "Cara poin dihitung" di bawah; di sini cukup urutannya (4 Desember 2026: terlalu banyak teks). --}}
    {{ $level === 'polres' ? 'Urut dari waktu penanganan tercepat' : 'Urut dari total poin' }}, {{ $bulanIni }}. <a class="fd-pill ev-pil-sub" href="#aturan-poin" onclick="document.getElementById('aturan-poin').open = true">Cara poin dihitung</a>
  </p>
  @if ($papan->isEmpty())
    <p class="ev-kosong">Belum ada tiket yang ditutup atau tanpa respons pada periode ini. Poin baru terhitung setelah tiket divalidasi dan ditutup.@if ($aktif->total() > 0) Saat ini ada {{ $angka($aktif->total()) }} tiket aktif dalam wilayah Anda. <a class="tautan-aksi" href="/tiket?status=aktif">Lihat tiket aktif</a>@endif</p>
  @else
    <ol class="ev-peringkat">
      @foreach ($papan as $i => $baris)
        @php
          $berperingkat = $level === 'polda' ? $baris['tiket'] + $baris['diam'] > 0 : $baris['rata_detik'] !== null;
          // Jumlah yang sama dengan pembagi poin per respon.
          $jumlahTiket = $baris['tiket'];
        @endphp
        <li class="ev-baris">
          {{-- Nomor urut selalu tampil, juga untuk yang belum punya respon (4 Desember 2026); medali hanya untuk yang berperingkat. --}}
          <span class="ev-rk{{ $berperingkat && $i < 3 ? ' is-medali is-'.($i + 1) : ($berperingkat ? '' : ' is-kosong') }}">{{ $i + 1 }}</span>
          <div class="ev-baris-isi">
            <b class="ev-nama">
              @if ($logo = $logoPolda[$baris['id']] ?? null)<img class="ev-logo" src="{{ $logo }}" alt="" width="24" height="32" loading="lazy">@endif
              @if ($level === 'polda')<a href="{{ request()->fullUrlWithQuery(['level' => 'polres', 'polda' => $baris['id'], 'aktif' => null]) }}#leaderboard">{{ $baris['nama'] }}</a>@else{{ $baris['nama'] }}@endif
            </b>
            <span class="ev-alasan">
              @if ($level === 'polda' && ! $berperingkat) Belum ada tiket ditutup atau tanpa respons pada periode ini.
              @else
              {{-- Yang tampil capaian penanganan kasusnya; rincian poin di tooltip berkalimat (7 Desember 2026), totalnya sudah tampil di kanan baris. --}}
              <span class="ev-tip-buka" tabindex="0">{{ $angka($jumlahTiket) }} dari {{ $angka($jumlahTiket + $baris['diam']) }} kasus tertangani
                @if ($baris['diam']) · {{ $angka($baris['diam']) }} tanpa respons @endif
                <span class="ev-tip" role="tooltip">
                  <span>Dari tiket yang ditutup: {{ $bertanda((int) $baris['respons']) }} poin kecepatan menanggapi dan {{ $bertanda((int) $baris['penyelesaian']) }} poin penyelesaian.</span>
                  @if ($baris['diam'])
                    <span>{{ $angka($baris['diam']) }} tiket tidak ditanggapi lebih dari {{ $teksDiam }}, {{ $baris['diam'] > 1 ? 'masing-masing '.$bertanda($poinDiAtasTigaJam).' poin, jadi '.$bertanda($baris['diam'] * $poinDiAtasTigaJam).' poin' : 'jadi '.$bertanda($poinDiAtasTigaJam).' poin' }}.</span>
                  @endif
                </span>
              </span>
              @if ($level === 'polres') · rata-rata {{ $baris['rata_detik'] === null ? '—' : \App\Support\Zona::durasi((int) round($baris['rata_detik'] / 60)).' dari '.$angka($baris['jumlah_durasi']).' tiket satuan' }}@endif
              @endif
            </span>
            <span class="ev-meter" aria-hidden="true"><i style="width: {{ max(0, (float) $baris['poin']) / $maksPoin * 100 }}%"></i></span>
          </div>
          <div class="ev-poin">
            <b class="fd-n{{ $baris['poin'] < 0 ? ' is-minus' : '' }}">{{ $bertanda((int) $baris['poin']) }}</b>
            <span>poin · {{ number_format((float) $baris['rata'], 2, ',', '.') }} per tiket</span>
          </div>
        </li>
      @endforeach
    </ol>
  @endif
</section>

<section class="fd-card ev-kartu" id="tiket-aktif" aria-labelledby="pg-kpi-aktif">
  <div class="ev-kepala"><h2 id="pg-kpi-aktif">Tiket aktif</h2></div>
  <p class="ev-sub">{{ $angka($aktif->total()) }} tiket sudah ditugaskan dan belum ditutup. Poinnya masih perkiraan, yaitu poin yang didapat kalau tiket ditutup sekarang.</p>
  <div class="ev-tabel-wrap">
    <table class="ev-tabel ev-tabel-aktif">
      <thead>
        <tr>
          <th scope="col">Tiket</th>
          <th scope="col">Satuan</th>
          <th scope="col">Ditugaskan ({{ \App\Support\Zona::label() }})</th>
          <th scope="col" class="num">Sudah berjalan</th>
          <th scope="col">Status</th>
          <th scope="col" class="num">Bukti</th>
          <th scope="col" class="num">Perkiraan poin</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($aktif as $baris)
          <tr>
            <td data-label="Tiket"><a href="/tiket/{{ $baris['tiket']->id }}">{{ $baris['tiket']->nomor }}</a></td>
            <td data-label="Satuan">{{ $baris['tiket']->satuanTujuan->nama }}</td>
            <td data-label="Ditugaskan">{{ $baris['ditugaskan']->copy()->timezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('d M Y, H.i') }}</td>
            <td data-label="Sudah berjalan" class="num">{{ \App\Support\Zona::durasi($baris['menit']) }}</td>
            <td data-label="Status">{{ $baris['tiket']->status->label() }}</td>
            <td data-label="Bukti" class="num">{{ $baris['tiket']->bukti_count }}</td>
            <td data-label="Perkiraan poin" class="num"><span class="ev-nilai"><b>{{ $baris['estimasi'] }}</b> <small class="ev-redup">{{ $baris['alasan'] }}</small></span></td>
          </tr>
        @empty
          <tr><td colspan="7">Tidak ada tiket aktif dalam wilayah Anda.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $aktif->links() }}
</section>

<div class="ev-dua">
  <section class="fd-card ev-kartu" aria-labelledby="pg-kpi-durasi">
    <div class="ev-kepala"><h2 id="pg-kpi-durasi">Lama penanganan</h2><span class="ev-redup">{{ $angka($kpi['ditutup']) }} tiket</span></div>
    <p class="ev-sub">Jumlah tiket ditutup, dikelompokkan menurut lamanya dari ditugaskan sampai diajukan (masa menunggu validasi tidak dihitung). Batas kelompoknya sama dengan aturan poin.</p>
    <div class="ev-bars">
      @foreach ($sebaran as $i => $baris)
        <span class="ev-bars-l">{{ $baris['label'] }}</span>
        <span class="ev-track" aria-hidden="true"><i style="width: {{ $baris['jumlah'] / $maksSebaran * 100 }}%; background: {{ $warnaSebaran[$i] }}"></i></span>
        <b class="fd-n">{{ $angka($baris['jumlah']) }}</b>
      @endforeach
    </div>
  </section>

  <section class="fd-card ev-kartu" aria-labelledby="pg-kpi-status">
    <div class="ev-kepala"><h2 id="pg-kpi-status">Status tiket</h2></div>
    <p class="ev-sub">Jumlah tiket menurut statusnya saat ini.</p>
    <div class="ev-bars">
      @foreach ($ringkas['tiket']['per_status'] as $status => $jumlah)
        <span class="ev-bars-l">{{ \App\Enums\StatusTiket::tryFrom($status)?->label() ?? ucfirst(str_replace('_', ' ', $status)) }}</span>
        <span class="ev-track" aria-hidden="true"><i style="width: {{ $jumlah / $maksStatus * 100 }}%; background: {{ $warnaStatus[$status] ?? 'var(--ink-400)' }}"></i></span>
        <b class="fd-n">{{ $angka($jumlah) }}</b>
      @endforeach
    </div>
  </section>
</div>

<section class="fd-card ev-kartu" aria-labelledby="pg-kpi-ba">
  <div class="ev-kepala"><h2 id="pg-kpi-ba">Dibanding bulan lalu</h2><span class="ev-redup">{{ $bulanLalu }} → {{ $bulanIni }}</span></div>
  <p class="ev-sub">Angka bulan ini dibandingkan dengan bulan sebelumnya.</p>
  <div class="ev-banding">
    <div>
      <span class="ev-angka-l">Tiket ditutup</span>
      <span class="ev-banding-n"><span class="ev-redup">{{ $perbandingan['tiket']['lalu'] }}</span> → <b class="fd-n">{{ $perbandingan['tiket']['ini'] }}</b></span>
      @if ($selisihTiket !== null)
        <span class="badge {{ $selisihTiket >= 0 ? 'badge-low' : 'badge-high' }}">{{ $selisihTiket >= 0 ? '+' : '−' }}{{ abs($selisihTiket) }}%</span>
      @else
        <span class="badge badge-neutral">Belum ada pembanding</span>
      @endif
    </div>
    <div>
      <span class="ev-angka-l">Rata-rata lama penanganan</span>
      <span class="ev-banding-n"><span class="ev-redup">{{ \App\Support\Zona::durasi($perbandingan['durasi']['lalu'] !== null ? (int) round($perbandingan['durasi']['lalu']) : null) }}</span> → <b class="fd-n">{{ \App\Support\Zona::durasi($perbandingan['durasi']['ini'] !== null ? (int) round($perbandingan['durasi']['ini']) : null) }}</b></span>
      @if ($selisihDurasi !== null)
        <span class="badge {{ $selisihDurasi <= 0 ? 'badge-low' : 'badge-high' }}">{{ $selisihDurasi >= 0 ? '+' : '−' }}{{ abs($selisihDurasi) }}%</span>
      @else
        <span class="badge badge-neutral">Belum ada pembanding</span>
      @endif
    </div>
  </div>
</section>

<details class="fd-card ev-kartu ev-aturan" id="aturan-poin">
  <summary><h2>Cara poin dihitung</h2><span class="ev-redup">Aturan poin respons dan penyelesaian</span></summary>
  <p class="ev-sub"><b>Total poin.</b> Poin = poin respons + poin penyelesaian + ({{ $bertanda($poinDiAtasTigaJam) }} × tiket tanpa respons lebih dari 3 jam). Yang dihitung: tiket yang ditutup pada periode ini dan tiket tanpa respons lebih dari 3 jam.</p>
  <p class="ev-sub"><b>Poin Polda.</b> Poin Polda = jumlah poin Polres di bawahnya + tiket yang dikerjakan Polda sendiri. Poin sudah termasuk poin penerima link penanganan.</p>
  <div class="ev-aturan-dua"><div>
  <p class="ev-sub"><b>Poin respons.</b> Waktu dihitung dari tiket ditugaskan sampai diajukan; masa menunggu validasi tidak dihitung. Kebijakan {{ $versiKebijakan }}, menunggu pengesahan.</p>
  <ul class="ev-aturan-daftar">
    @foreach ($aturanPoin as $baris)
      <li><span>{{ $baris['label'] }}</span><span class="badge {{ $baris['poin'] >= 8 ? 'badge-low' : ($baris['poin'] >= 5 ? 'badge-medium' : 'badge-high') }}">{{ $baris['poin'] }} poin</span></li>
    @endforeach
    <li><span>Lebih dari {{ $batasDiam }} menit</span><span class="badge badge-critical">{{ $poinDiAtasTigaJam }} poin</span></li>
  </ul>
  </div><div>
  <p class="ev-sub"><b>Poin penyelesaian</b> (usulan, belum disetujui). Dihitung dari tiket terkirim sampai bukti penyelesaian.</p>
  <ul class="ev-aturan-daftar">
    @php $batasSebelum = 0; @endphp
    @foreach ($aturanSelesai as $baris)
      <li><span>{{ $batasSebelum === 0 ? 'Sampai '.$fmtMenit($baris['maks_menit']) : $fmtMenit($batasSebelum).' sampai '.$fmtMenit($baris['maks_menit']) }}</span><span class="badge {{ $baris['poin'] >= 8 ? 'badge-low' : ($baris['poin'] >= 5 ? 'badge-medium' : 'badge-high') }}">{{ $baris['poin'] }} poin</span></li>
      @php $batasSebelum = $baris['maks_menit']; @endphp
    @endforeach
    <li><span>Lebih dari {{ $fmtMenit($batasSebelum) }}</span><span class="badge badge-critical">{{ $poinSelesaiLewat }} poin</span></li>
  </ul>
  </div></div>
</details>

@push('skrip')
<script>
(() => {
  // Didelegasikan ke document: saat pil periode diklik isi halaman ditukar tanpa muat ulang (ganti-isi.js), jadi tombol dan dialognya elemen baru tanpa pendengar.
  document.addEventListener('click', (e) => {
    const dialog = document.getElementById('pgRentangDialog');
    if (!dialog) return;
    if (e.target.closest('#pgRentangTombol')) { dialog.showModal(); document.getElementById('pgDari').focus(); }
    // Batal, atau klik di luar kotak, menutup pop-up.
    else if (e.target === dialog || e.target.closest('#pgRentangDialog [data-tutup]')) dialog.close();
  });
})();
</script>
@endpush
@endsection
