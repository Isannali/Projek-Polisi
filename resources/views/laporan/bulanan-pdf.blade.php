<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan bulanan {{ $bulan->locale('id')->translatedFormat('F Y') }}</title>
@php
  // Template sama dengan Laporan aduan (laporan/aduan-pdf): halaman 1440 × 810, sampul, lalu latar bersama tiap halaman.
  $gambar = fn (string $nama) => 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('assets/img/'.$nama)));
  $n = fn ($x) => number_format((int) $x, 0, ',', '.');
  $persen = fn ($a, $b) => $b > 0 ? round($a / $b * 100).'%' : '0%';
  $namaBulan = \Illuminate\Support\Str::upper($bulan->locale('id')->translatedFormat('F Y'));
  $periode = $sampai ? '1 – '.$sampai->locale('id')->translatedFormat('j F Y') : $bulan->locale('id')->translatedFormat('F Y');
  $level = $data['isu_per_level'] ?? [];
  $totalIsu = array_sum($level);
  $sentimen = $data['sentimen'] ?? ['positif' => 0, 'netral' => 0, 'negatif' => 0];
  $totalSentimen = array_sum($sentimen);
  $konten = (int) ($data['konten_terkumpul'] ?? $totalSentimen);
  $platform = $data['konten_per_platform'] ?? [];
  // Rekap lama belum menyimpan sentimen per platform: kolomnya tampil "–".
  $sentimenPlatform = $data['sentimen_per_platform'] ?? null;
  $kata = collect($data['isu_per_kata'] ?? [])->groupBy('kata')->map(fn ($g) => $g->sum('jumlah'))->sortDesc()->take(8);
  $kotak = [
      ['POSTINGAN TERKUMPUL', $n($konten), count($platform).' platform'],
      ['DATA TERDETEKSI', $n($totalIsu), $n($level['kritis'] ?? 0).' Kritis · '.$n($level['tinggi'] ?? 0).' Tinggi'],
      ['TIKET KE POLDA', $n($data['tiket_dikirim'] ?? 0), $n($data['tiket_dibuat'] ?? 0).' tiket dibuat'],
  ];
  $kotak[] = ['TIKET SELESAI', $n($data['tiket_tertangani'] ?? 0), $n($data['tiket_terlambat'] ?? 0).' terlambat penanganan'];
@endphp
<style>
  /* Margin bawah 165pt: isi berhenti di atas logo Polisi Bersama Masyarakat dan logo SAS di kaki latar (puncak logo ±656pt). */
  @page { margin: 66pt 27pt 165pt; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 14pt; color: #111827; }
  .latar { position: fixed; top: -66pt; left: -27pt; width: 1440pt; height: 810pt; z-index: -1; }
  .judul-hal { position: fixed; top: -56pt; left: 0; right: 0; text-align: center; font-size: 26pt; font-weight: bold; z-index: -1; }
  .sampul { height: 575pt; page-break-after: always; }
  .penuh { position: absolute; top: -66pt; left: -27pt; width: 1440pt; height: 810pt; z-index: 1; }
  /* Huruf dan bayangan sama dengan judul yang tercetak di sampul Laporan aduan (Anton, OFL); dompdf tanpa text-shadow dan mengabaikan line-height huruf ini, jadi tiap baris diletakkan sendiri dan bayangannya salinan bergeser. */
  @font-face { font-family: 'Anton'; src: url('{{ resource_path('fonts/anton-regular.ttf') }}') format('truetype'); }
  .judul-sampul { position: absolute; left: 0; width: 1386pt; text-align: center; z-index: 3; color: #8b6c0a; font-family: Anton, DejaVu Sans, sans-serif; font-size: 86pt; }
  .judul-sampul.bayang { z-index: 2; color: #5c5c5c; left: 4pt; }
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
  .ket { font-size: 13pt; color: #374151; margin: 8pt 0 0; }
  /* 17 Polda harus muat satu halaman. */
  table.data.rapat th { font-size: 13pt; padding: 8pt 8pt; }
  table.data.rapat td { font-size: 13pt; padding: 4.5pt 10pt; }
  ol.catatan { margin: 0 60pt; padding-left: 34pt; font-size: 19pt; line-height: 1.6; background: rgba(255, 255, 255, .93); border: 1pt solid #d9d9d9; padding-top: 18pt; padding-bottom: 18pt; padding-right: 24pt; }
  ol.catatan li { margin-bottom: 6pt; }
</style>
</head>
<body>
<div class="sampul">
  <img class="penuh" src="{{ $gambar('laporan-bulanan-sampul.jpg') }}" alt="">
  @foreach (['LAPORAN BULANAN' => 275, 'PEMANTAUAN MEDIA SOSIAL SAS' => 367] as $baris => $y)
    <div class="judul-sampul bayang" style="top: {{ $y + 4 }}pt">{{ $baris }}</div>
    <div class="judul-sampul" style="top: {{ $y }}pt">{{ $baris }}</div>
  @endforeach
  <div class="tanggal">{{ $namaBulan }}</div>
</div>

<img class="latar" src="{{ $gambar('laporan-bulanan-latar.jpg') }}" alt="">
<div class="judul-hal">Laporan Bulanan {{ $bulan->locale('id')->translatedFormat('F Y') }}</div>

<div class="halaman">
  <p class="sub">Rekapitulasi periode {{ $periode }}</p>
  {{-- Empat kartu dalam satu baris supaya grid tetap rapat tanpa baris kedua yang timpang. --}}
  <table class="kotak"><tr>
    @foreach ($kotak as [$label, $angka, $ket])
      <td><div class="kotak-kepala">{{ $label }}</div><div class="kotak-angka">{{ $angka }}</div><div class="kotak-ket">{{ $ket }}</div></td>
    @endforeach
  </tr></table>
</div>

@php
  $perPolda = collect($data['per_polda'] ?? []);
@endphp
@if ($perPolda->isNotEmpty())
<div class="halaman">
  <p class="tabel-judul">Indeks Kinerja per Polda</p>
  <table class="data rapat">
    <thead><tr><th class="c">NO</th><th>POLDA</th><th class="r">TIKET DITERIMA</th><th class="r">SELESAI</th><th class="r">TERLAMBAT</th><th class="r">TANPA RESPONS</th><th class="r">NILAI INDEKS KINERJA</th></tr></thead>
    <tbody>
    @foreach ($perPolda as $p)
      <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $p['nama'] }}</td><td class="r">{{ $n($p['diterima']) }}</td><td class="r">{{ $n($p['selesai']) }}</td><td class="r">{{ $n($p['terlambat']) }}</td><td class="r">{{ $n($p['tanpa_respons']) }}</td><td class="r"><b>{{ ($p['poin'] > 0 ? '+' : '').$n($p['poin']) }}</b></td></tr>
    @endforeach
      <tr class="jumlah"><td></td><td>Jumlah</td><td class="r">{{ $n($perPolda->sum('diterima')) }}</td><td class="r">{{ $n($perPolda->sum('selesai')) }}</td><td class="r">{{ $n($perPolda->sum('terlambat')) }}</td><td class="r">{{ $n($perPolda->sum('tanpa_respons')) }}</td><td class="r">{{ ($perPolda->sum('poin') > 0 ? '+' : '').$n($perPolda->sum('poin')) }}</td></tr>
    </tbody>
  </table>
</div>
@endif

<div class="halaman">
  <p class="tabel-judul">Postingan per Platform</p>
  <table class="data">
    <thead>
      <tr><th class="c" rowspan="2">NO</th><th rowspan="2">PLATFORM</th><th class="r" rowspan="2">JUMLAH<br>POSTINGAN</th><th class="r" rowspan="2">% DARI SEMUA<br>POSTINGAN</th>
        <th class="c" colspan="3">JUMLAH POSTINGAN PER SENTIMEN</th><th class="r" rowspan="2">% NEGATIF DI<br>PLATFORM INI</th></tr>
      <tr><th class="r">POSITIF</th><th class="r">NETRAL</th><th class="r">NEGATIF</th></tr>
    </thead>
    <tbody>
    @forelse ($platform as $kode => $jumlah)
      @php $s = $sentimenPlatform[$kode] ?? null; @endphp
      <tr><td class="c">{{ $loop->iteration }}</td><td>{{ \App\Enums\Platform::label($kode) }}</td><td class="r">{{ $n($jumlah) }}</td><td class="r">{{ $persen($jumlah, $konten) }}</td>
        @if ($sentimenPlatform !== null)
          <td class="r">{{ $n($s['positif'] ?? 0) }}</td><td class="r">{{ $n($s['netral'] ?? 0) }}</td><td class="r">{{ $n($s['negatif'] ?? 0) }}</td><td class="r">{{ $persen($s['negatif'] ?? 0, $jumlah) }}</td>
        @else
          <td class="r">–</td><td class="r">–</td><td class="r">–</td><td class="r">–</td>
        @endif
      </tr>
    @empty
      <tr><td colspan="8">Tidak ada postingan.</td></tr>
    @endforelse
      <tr class="jumlah"><td></td><td>Jumlah</td><td class="r">{{ $n($konten) }}</td><td class="r">{{ $konten > 0 ? '100%' : '0%' }}</td>
        @if ($sentimenPlatform !== null)
          @php $jumlahNegatif = collect($sentimenPlatform)->sum('negatif'); @endphp
          <td class="r">{{ $n(collect($sentimenPlatform)->sum('positif')) }}</td><td class="r">{{ $n(collect($sentimenPlatform)->sum('netral')) }}</td><td class="r">{{ $n($jumlahNegatif) }}</td><td class="r">{{ $persen($jumlahNegatif, $konten) }}</td>
        @else
          <td class="r">–</td><td class="r">–</td><td class="r">–</td><td class="r">–</td>
        @endif
      </tr>
    </tbody>
  </table>
  <p class="ket">% dari semua postingan = bagian platform itu dari seluruh postingan yang terkumpul bulan ini. % negatif di platform ini = postingan bersentimen negatif dibagi jumlah postingan platform itu.</p>
</div>

<div class="halaman">
  <table class="dua"><tr>
    <td>
      <p class="tabel-judul">Data per Tingkat</p>
      <table class="data">
        <thead><tr><th class="c">NO</th><th>TINGKAT</th><th class="r">JUMLAH DATA</th><th class="r">PERSENTASE SENTIMEN</th></tr></thead>
        <tbody>
        @foreach (['kritis' => 'Kritis', 'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'] as $kunci => $label)
          <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $label }}</td><td class="r">{{ $n($level[$kunci] ?? 0) }}</td><td class="r">{{ $persen((int) ($level[$kunci] ?? 0), $totalIsu) }}</td></tr>
        @endforeach
          <tr class="jumlah"><td></td><td>Jumlah</td><td class="r">{{ $n($totalIsu) }}</td><td class="r">{{ $totalIsu > 0 ? '100%' : '0%' }}</td></tr>
        </tbody>
      </table>
    </td>
    <td>
      <p class="tabel-judul">Sentimen Postingan</p>
      <table class="data">
        <thead><tr><th class="c">NO</th><th>SENTIMEN</th><th class="r">JUMLAH POSTINGAN</th><th class="r">% DARI SEMUA POSTINGAN</th></tr></thead>
        <tbody>
        @foreach (['positif' => 'Positif', 'netral' => 'Netral', 'negatif' => 'Negatif'] as $kunci => $label)
          <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $label }}</td><td class="r">{{ $n($sentimen[$kunci] ?? 0) }}</td><td class="r">{{ $persen((int) ($sentimen[$kunci] ?? 0), $totalSentimen) }}</td></tr>
        @endforeach
          <tr class="jumlah"><td></td><td>Jumlah</td><td class="r">{{ $n($totalSentimen) }}</td><td class="r">{{ $totalSentimen > 0 ? '100%' : '0%' }}</td></tr>
        </tbody>
      </table>
    </td>
  </tr></table>
</div>

<div class="halaman">
  <p class="tabel-judul">Kata Kunci Terbanyak</p>
  <table class="data">
    <thead><tr><th class="c">NO</th><th>KATA KUNCI</th><th class="r">JUMLAH DATA</th></tr></thead>
    <tbody>
    @forelse ($kata as $nama => $jumlah)
      <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $nama }}</td><td class="r">{{ $n($jumlah) }}</td></tr>
    @empty
      <tr><td colspan="3">Tidak ada data.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>

{{-- Catatan disembunyikan sementara atas permintaan klien (8 Des 2026); buka kembali dengan menghapus komentar ini. --}}
{{--
<div class="halaman">
  <p class="tabel-judul" style="margin-left:60pt">Catatan</p>
  <ol class="catatan">
    @foreach ($catatan as $kalimat)<li>{{ $kalimat }}</li>@endforeach
  </ol>
</div>
--}}
</body>
</html>
