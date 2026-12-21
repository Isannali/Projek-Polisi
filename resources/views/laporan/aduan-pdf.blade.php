<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $periode['judul'] }} {{ $periode['label'] }}</title>
@php
  $harian ??= false;
  // Mengikuti template "Laporan aduan masyarakat di media sosial" (Canva, 1440 × 810): sampul, lalu tabel di latar yang sama tiap halaman.
  $gambar = fn (string $nama) => 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('assets/img/'.$nama)));
  $tanggalJudul = \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($periode['label']));
  $n = fn ($x) => number_format((int) $x, 0, ',', '.');
  $poldaSaja = $cakupan->jenis !== 'mabes';
  $ukuran = mb_strlen($periode['label']) > 24 ? 20 : 27; // rentang tanggal panjang tetap muat di kotak
  $atas = 84; // margin atas halaman (pt); posisi di bawah ditulis sebagai koordinat halaman dikurangi $atas
  $bawah = 165;
@endphp
<style>
  /* Margin bawah 165pt: isi berhenti di atas logo Polisi Bersama Masyarakat dan logo SAS di kaki latar (puncak logo ±656pt). */
  @page { margin: {{ $atas }}pt 27pt {{ $bawah }}pt; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 14pt; color: #111827; }
  /* Latar fixed muncul di semua halaman; sampul menimpanya di halaman 1. */
  .latar { position: fixed; top: -{{ $atas }}pt; left: -27pt; width: 1440pt; height: 810pt; z-index: -1; }
  .penuh { position: absolute; top: -{{ $atas }}pt; left: -27pt; width: 1440pt; height: 810pt; z-index: 1; }
  .tanggal, .cakupan { z-index: 2; }
  .sampul { height: {{ 810 - $atas - $bawah - 4 }}pt; page-break-after: always; }
  /* Kotak merah tanggal di sampul: x 467–971, y 620–683 pada halaman. */
  .tanggal { position: absolute; top: {{ 651.5 - 0.88 * $ukuran - $atas }}pt; left: 440pt; width: 504pt; text-align: center; color: #111827; font-size: {{ $ukuran }}pt; font-weight: bold; }
  .cakupan { position: absolute; top: {{ 702 - $atas }}pt; left: 241pt; width: 904pt; text-align: center; color: #8b6c0a; font-size: 20pt; font-weight: bold; }
  .judul { position: fixed; z-index: -1; top: {{ 8 - $atas }}pt; left: 0; right: 0; text-align: center; font-size: 25pt; font-weight: bold; line-height: 1.1; }
  .judul small { display: block; font-size: 14pt; font-weight: normal; color: #374151; margin-top: 8pt; }
  /* Judul laporan di sampul, tepat di atas kotak tanggal. */
  .judul-sampul { position: absolute; top: {{ 574 - $atas }}pt; left: 241pt; width: 904pt; text-align: center; color: #8b6c0a; font-size: 26pt; font-weight: bold; z-index: 2; }
  .halaman { page-break-after: always; }
  .sub { text-align: center; font-size: 17pt; color: #374151; margin: 14pt 0 14pt; }
  table.kotak { border-collapse: separate; border-spacing: 14pt 0; }
  table.kotak td { padding: 0; text-align: center; }
  .kotak-kepala { background: #f5c400; color: #111827; font-weight: bold; font-size: 15pt; padding: 16pt 4pt; }
  .kotak-angka { font-size: 52pt; font-weight: bold; padding: 24pt 4pt 28pt; }
  .tabel-judul { font-size: 21pt; font-weight: bold; margin: 22pt 0 10pt; }
  ol.rek { margin: 0; padding: 18pt 28pt 12pt 44pt; font-size: 19pt; line-height: 1.5; background: rgba(255, 255, 255, .93); border: 1pt solid #d9d9d9; }
  ol.rek li { margin-bottom: 8pt; }
  /* Tabel per Polda memakai gaya tabel detail (th 15pt setinggi 60pt, td 14pt); hanya angka dipusatkan. */
  table.polda td.r { text-align: center; font-weight: bold; }
  table.polda tr.sisa td { background: rgba(255, 255, 255, .93); }
  table { width: 100%; border-collapse: collapse; table-layout: fixed; }
  th { background: #f5c400; color: #111827; height: 60pt; padding: 0 8pt; font-size: 15pt; border: 1pt solid #fff; }
  td { background: rgba(255, 255, 255, .93); padding: 10pt 12pt; vertical-align: middle; border: 1pt solid #d9d9d9; word-wrap: break-word; }
  tr { page-break-inside: avoid; }
  ul { margin: 0; padding-left: 16pt; }
  .no { text-align: center; font-weight: bold; }
  .ss { text-align: center; }
  .ss img { max-width: 180pt; max-height: 210pt; } /* dua baris ber-screenshot tetap muat satu halaman di atas logo kaki */
  .tebal { font-weight: bold; font-style: italic; }
  .pecah { word-break: break-all; }
  .samar { color: #6b7280; font-size: 10pt; }
  td.akun { padding: 10pt 6pt; }
  td.akun ul { padding-left: 12pt; }
  td.langkah { font-size: 11pt; line-height: 1.2; padding: 8pt 10pt; }
  td.langkah li { margin-bottom: 2pt; }
  .penutup { margin: 10pt 0 0; padding: 10pt 12pt; font-size: 13pt; background: rgba(255, 255, 255, .93); border: 1pt solid #d9d9d9; page-break-inside: avoid; }
</style>
</head>
<body>
<div class="sampul">
  <img class="penuh" src="{{ $gambar('laporan-aduan-sampul.jpg') }}" alt="">
  {{-- Sampul tanpa judul kecil di atas (9 Des 2026): judul dan tanggal sudah ada di tengah sampul. --}}
  <div class="tanggal">{{ $periode['label'] }}</div>
  <div class="judul-sampul">{{ $periode['judul'] }}</div>
  @if ($poldaSaja)<div class="cakupan">{{ \Illuminate\Support\Str::upper($cakupan->nama) }}</div>@endif
</div>

<img class="latar" src="{{ $gambar('laporan-bulanan-latar.jpg') }}" alt="">
<div class="judul">{{ $periode['judul'] }}<small>{{ $tanggalJudul }}{{ $poldaSaja ? ' · '.$cakupan->nama : '' }}</small></div>

{{-- Halaman ringkasan pimpinan dan tabel per Polda disembunyikan sementara atas permintaan klien (5 Des 2026); hapus "false &&" untuk memunculkan lagi. --}}
@if (false && $ringkasan['total'] > 0)
{{-- Ringkasan eksekutif untuk pimpinan: angka dan rekomendasi disusun dari data tiket, bukan Autonomus. --}}
<div class="halaman">
  <p class="sub">Ringkasan untuk pimpinan · {{ $ringkasan['total'] }} aduan{{ $periode['kategori'] ? ' kategori '.\Illuminate\Support\Str::lower(\App\Services\Laporan\LaporanAduan::labelKategori($periode['kategori'])) : '' }}</p>
  <table class="kotak"><tr>
    @foreach ([['ADUAN', $ringkasan['total']], ['KRITIS', $ringkasan['kritis']], ['BELUM DITINDAKLANJUTI', $ringkasan['belum']], ['TERLAMBAT', $ringkasan['terlambat']], ['TERTANGANI', $ringkasan['selesai']]] as [$label, $angka])
      <td style="background:rgba(255,255,255,.95);border:1pt solid #d9d9d9"><div class="kotak-kepala">{{ $label }}</div><div class="kotak-angka">{{ $n($angka) }}</div></td>
    @endforeach
  </tr></table>
  <p class="tabel-judul">Rekomendasi untuk pimpinan</p>
  <ol class="rek">@foreach ($ringkasan['rekomendasi'] as $kalimat)<li>{{ $kalimat }}</li>@endforeach</ol>
</div>

<div class="halaman">
  <p class="tabel-judul" style="margin-top:12pt">Ringkasan dan rekomendasi per Polda</p>
  <table class="polda">
    <thead><tr><th style="width:16%">POLDA</th><th style="width:7%">ADUAN</th><th style="width:7%">KRITIS</th><th style="width:11%">BELUM DITINDAK-<br>LANJUTI</th><th style="width:10%">TERLAMBAT</th><th style="width:10%">TERTANGANI</th><th>REKOMENDASI</th></tr></thead>
    <tbody>
    @foreach ($ringkasan['per_polda'] as $p)
      <tr><td><b>{{ $p['nama'] }}</b></td><td class="r">{{ $n($p['total']) }}</td><td class="r">{{ $n($p['kritis']) }}</td><td class="r">{{ $n($p['belum']) }}</td><td class="r">{{ $n($p['terlambat']) }}</td><td class="r">{{ $n($p['selesai']) }}</td><td>{{ $p['rekomendasi'] }}</td></tr>
    @endforeach
    </tbody>
  </table>
</div>
@endif

<table>
  <thead><tr>
    @php $w = $harian ? [4, 10, 13, 16, 13, 12] : [6, 19, 18, 23, 15, 19]; @endphp{{-- harian: sisa 32% untuk kolom Langkah Rekomendasi (hanya respon awal, permintaan klien 10 Des 2026) agar dua baris ber-screenshot tetap muat satu halaman --}}
    <th style="width:{{ $w[0] }}%">NO</th><th style="width:{{ $w[1] }}%">NAMA AKUN</th><th style="width:{{ $w[2] }}%">TANGGAL KOMEN/<br>JUDUL KONTEN</th>
    <th style="width:{{ $w[3] }}%">URAIAN SINGKAT<br>HASIL PEMANTAUAN</th><th style="width:{{ $w[4] }}%">SCREENSHOT</th><th style="width:{{ $w[5] }}%">TAUTAN BERITA</th>
    @if ($harian)<th>LANGKAH<br>REKOMENDASI</th>@endif
  </tr></thead>
  <tbody>
  @forelse ($baris as $i => $b)
    <tr>
      <td class="no">{{ $i + 1 }}</td>
      <td class="akun">@php $profil = $b['tautan_akun'] !== $b['tautan_berita'] ? $b['tautan_akun'] : null; @endphp{{-- berita: tautan akun = tautan berita, cukup sekali di kolom terakhir --}}
        @if ($b['akun'] || $profil)<ul>@if ($b['akun'])<li>{{ $b['akun'] }}</li>@endif @if ($profil)<li class="pecah"><a href="{{ $profil }}" style="color:#1765b5">{{ \Illuminate\Support\Str::limit($profil, 70) }}</a></li>@endif</ul>@else—@endif</td>
      <td><ul><li>{{ $b['tanggal'] }}</li>@if ($b['judul'])<li>{{ $b['judul'] }}</li>@endif</ul>@if ($b['platform'])<br><div class="tebal" style="padding-left:16pt">{{ $b['platform'] }}</div>@endif</td>
      <td><ul><li>{{ $b['uraian'] }}</li></ul><br>
        <div class="tebal" style="padding-left:16pt">@foreach ($b['polres'] as $polres){{ \Illuminate\Support\Str::upper($polres) }}<br>@endforeach{{ \Illuminate\Support\Str::upper((string) $b['polda']) }}</div>
      </td>
      <td class="ss">@if ($b['screenshot'])<img src="{{ $b['screenshot'] }}" alt="Screenshot">@else<span class="samar">Tidak ada gambar</span>@endif</td>
      <td class="pecah">@if ($b['tautan_berita'])<a href="{{ $b['tautan_berita'] }}" style="color:#1765b5">{{ \Illuminate\Support\Str::limit($b['tautan_berita'], 70) }}</a>{{-- tautan RSS berita bisa ratusan huruf: baris lebih tinggi dari halaman dan halaman sebelumnya kosong --}}@else—@endif</td>
      @if ($harian)<td class="langkah">@if ($b['langkah'])<ul>@if ($b['respon_awal'] ?? null)<li><b>Respon awal:</b> {{ $b['respon_awal'] }}</li>@endif</ul>@else<span class="samar">Sudah tertangani</span>@endif</td>@endif
    </tr>
  @empty
    <tr><td colspan="{{ $harian ? 7 : 6 }}" class="samar" style="padding:60pt; text-align:center">Tidak ada tiket aduan pada periode ini.</td></tr>
  @endforelse
  </tbody>
</table>
{{-- Sekali per laporan, bukan di tiap baris: di tiap baris sel langkah terlalu tinggi dan dua aduan tidak lagi muat satu halaman. --}}
@if ($harian && $baris->contains(fn ($b) => $b['langkah']))<p class="penutup"><b>Catatan:</b> {{ config('langkah_rekomendasi.penutup') }}</p>@endif
</body>
</html>
