@php
  // Batas "tanpa respons" mengikuti baris terakhir tabel poin (Sistem › Poin & tiket).
  $batasDiam = intdiv(\App\Services\Tiket\PoinRespons::batasPenaltiDetik(), 60);
  $teksDiam = $batasDiam % 60 ? $batasDiam.' menit' : intdiv($batasDiam, 60).' jam';
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap kinerja {{ $levelLabel }} {{ $bulanIni }}</title>
@php
  // Templat sama dengan Laporan bulanan (laporan/bulanan-pdf): halaman 1440 × 810, sampul, lalu latar bersama tiap halaman.
  $gambar = fn (string $nama) => 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('assets/img/'.$nama)));
  $logo = fn (?string $url) => $url ? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path(ltrim($url, '/')))) : null;
  $n = fn ($x) => number_format((int) $x, 0, ',', '.');
  $judul = 'REKAP KINERJA '.\Illuminate\Support\Str::upper($levelLabel).($level === 'polres' && $poldaNama ? '<br>'.e(\Illuminate\Support\Str::upper($poldaNama)) : '');
  $berperingkat = fn (array $b) => $level === 'polda' ? $b['tiket'] + $b['diam'] > 0 : $b['rata_detik'] !== null;
  $kotak = [
      ['TIKET DITUTUP', $n($kpi['ditutup']), 'dalam periode ini'],
      ['SELESAI ≤ 1 JAM', $kpi['ditutup'] > 0 ? round($kpi['selesaiSatuJam'] / $kpi['ditutup'] * 100).'%' : '–', $n($kpi['selesaiSatuJam']).' dari '.$n($kpi['ditutup']).' tiket ditutup'],
      ['RATA-RATA DURASI', $kpi['rataDurasi'] === null ? '–' : $n($kpi['rataDurasi']).' mnt', 'ditugaskan sampai diajukan, tanpa menunggu validasi'],
      ['TOTAL POIN', $n($kpi['poinTotal']), 'rata-rata '.number_format($kpi['poinRata'], 2, ',', '.').' per tiket'],
  ];
  $tanpaRespons = $papan->filter(fn (array $b) => $b['diam'] > 0)->sortByDesc('diam')->values();
@endphp
<style>
  /* Margin bawah 165pt: isi berhenti di atas logo Polisi Bersama Masyarakat dan logo SAS di kaki latar (puncak logo ±656pt). */
  @page { margin: 66pt 27pt 165pt; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 14pt; color: #111827; }
  .latar { position: fixed; top: -66pt; left: -27pt; width: 1440pt; height: 810pt; z-index: -1; }
  .judul-hal { position: fixed; top: -56pt; left: 0; right: 0; text-align: center; font-size: 26pt; font-weight: bold; z-index: -1; }
  .sampul { height: 575pt; page-break-after: always; }
  .penuh { position: absolute; top: -66pt; left: -27pt; width: 1440pt; height: 810pt; z-index: 1; }
  .judul-sampul { position: absolute; top: 318pt; left: 0; width: 1386pt; text-align: center; z-index: 2; color: #8b6c0a; font-family: DejaVu Sans, sans-serif; font-weight: bold; font-size: 46pt; line-height: 1.15; }
  .tanggal { position: absolute; top: 568pt; left: 440pt; width: 504pt; text-align: center; color: #111827; font-size: 26pt; font-weight: bold; z-index: 2; }
  .halaman { page-break-after: always; }
  .halaman:last-child { page-break-after: auto; }
  .sub { text-align: center; font-size: 19pt; color: #374151; margin: 0 0 24pt; }
  table.kotak { width: 100%; border-collapse: separate; border-spacing: 16pt 0; table-layout: fixed; }
  table.kotak td { background: rgba(255, 255, 255, .95); border: 1pt solid #d9d9d9; vertical-align: top; padding: 0; }
  .kotak-kepala { background: #f5c400; color: #111827; font-weight: bold; font-size: 16pt; text-align: center; padding: 14pt 6pt; }
  .kotak-angka { font-size: 52pt; font-weight: bold; text-align: center; padding: 26pt 6pt 8pt; color: #111827; }
  .kotak-ket { font-size: 16pt; text-align: center; color: #4b5563; padding: 0 8pt 26pt; }
  table.dua { width: 100%; border-collapse: separate; border-spacing: 18pt 0; }
  table.dua > tbody > tr > td { width: 50%; vertical-align: top; padding: 0; }
  .tabel-judul { font-size: 21pt; font-weight: bold; margin: 0 0 10pt; }
  table.data { width: 100%; border-collapse: collapse; }
  table.data th { background: #f5c400; color: #111827; font-size: 15pt; padding: 13pt 10pt; border: 1pt solid #fff; }
  table.data td { background: rgba(255, 255, 255, .95); padding: 11pt 12pt; border: 1pt solid #d9d9d9; font-size: 16pt; }
  table.data td.r, table.data th.r { text-align: right; }
  table.data td.c, table.data th.c { text-align: center; width: 54pt; }
  table.data tr.jumlah td { font-weight: bold; background: #f3f4f6; }
  /* 17 Polda harus muat satu halaman. */
  table.data.rapat th { font-size: 13pt; padding: 8pt 8pt; }
  table.data.rapat td { font-size: 13pt; padding: 4.5pt 10pt; }
  ol.catatan { margin: 0 60pt; padding-left: 34pt; font-size: 19pt; line-height: 1.6; background: rgba(255, 255, 255, .93); border: 1pt solid #d9d9d9; padding-top: 18pt; padding-bottom: 18pt; padding-right: 24pt; }
  ol.catatan li { margin-bottom: 6pt; }
</style>
<style>
  /* Tabel peringkat boleh berlanjut ke halaman berikutnya; kepala tabel diulang. */
  table.data.rapat td.logo { width: 30pt; text-align: center; padding: 2pt 4pt; }
  table.data.rapat td.logo img { height: 22pt; }
  .kaki { margin: 0 0 10pt; font-size: 13pt; color: #374151; }
  .kosong { text-align: center; font-size: 19pt; color: #374151; background: rgba(255, 255, 255, .93); border: 1pt solid #d9d9d9; padding: 40pt; margin: 0 60pt; }
</style>
</head>
<body>
<div class="sampul">
  <img class="penuh" src="{{ $gambar('laporan-bulanan-sampul.jpg') }}" alt="">
  <div class="judul-sampul">{!! $judul !!}</div>
  <div class="tanggal">{{ \Illuminate\Support\Str::upper($bulanIni) }}</div>
</div>

<img class="latar" src="{{ $gambar('laporan-bulanan-latar.jpg') }}" alt="">
<div class="judul-hal">Rekap Kinerja {{ $levelLabel }} · {{ $bulanIni }}</div>

<div class="halaman">
  <p class="sub">Ringkasan {{ $papan->count() }} {{ $levelLabel }} · pembanding: {{ $bulanLalu }} ({{ $n($perbandingan['tiket']['lalu']) }} tiket ditutup)</p>
  <table class="kotak"><tr>
    @foreach ($kotak as [$label, $angka, $ket])
      <td><div class="kotak-kepala">{{ $label }}</div><div class="kotak-angka">{{ $angka }}</div><div class="kotak-ket">{{ $ket }}</div></td>
    @endforeach
  </tr></table>
</div>

<div class="halaman">
  <p class="tabel-judul" style="margin-bottom:4pt">Peringkat {{ $levelLabel }}</p>
  @if ($papan->isEmpty())
    <p class="kosong">Belum ada tiket pada periode ini.</p>
  @else
  <p class="kaki">Total poin = poin respons + poin penyelesaian + ({{ $poinDiAtasTigaJam }} × tiket tanpa respons lebih dari {{ $teksDiam }}). Tanda – berarti belum ada tiket pada periode ini.</p>
  <table class="data rapat">
    <thead><tr><th class="c">NO</th><th colspan="2">{{ \Illuminate\Support\Str::upper($levelLabel) }}</th><th class="r">TIKET DITUTUP</th><th class="r">POIN RESPONS</th><th class="r">POIN PENYELESAIAN</th><th class="r">TANPA RESPONS</th><th class="r">TOTAL POIN</th></tr></thead>
    <tbody>
    @foreach ($papan->values() as $i => $b)
      <tr>
        <td class="c">{{ $berperingkat($b) ? $i + 1 : '–' }}</td>
        <td class="logo">@if ($l = $logo($logoPolda[$b['id']] ?? null))<img src="{{ $l }}" alt="">@endif</td>
        <td>{{ $b['nama'] }}</td>
        <td class="r">{{ $n($b['tiket']) }}</td><td class="r">{{ $n($b['respons']) }}</td><td class="r">{{ $n($b['penyelesaian']) }}</td><td class="r">{{ $n($b['diam']) }}</td><td class="r"><b>{{ $n($b['poin']) }}</b></td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div class="halaman">
  <p class="tabel-judul">Perlu tindak lanjut: tiket tanpa respons lebih dari {{ $teksDiam }}</p>
  @if ($tanpaRespons->isEmpty())
    <p class="kosong">Tidak ada {{ $levelLabel }} dengan tiket tanpa respons pada periode ini.</p>
  @else
  <table class="data rapat">
    <thead><tr><th class="c">NO</th><th>{{ \Illuminate\Support\Str::upper($levelLabel) }}</th><th class="r">TIKET TANPA RESPONS</th><th class="r">POIN TERPOTONG</th></tr></thead>
    <tbody>
    @foreach ($tanpaRespons as $b)
      <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $b['nama'] }}</td><td class="r">{{ $n($b['diam']) }}</td><td class="r">{{ $n($b['diam'] * $poinDiAtasTigaJam) }}</td></tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>
</body>
</html>
