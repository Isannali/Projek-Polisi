<!doctype html>
<html lang="id">
<head><meta charset="UTF-8"><title>Laporan Data</title>
<style>
  @page { margin:16mm 18mm 18mm; }
  * { box-sizing:border-box; }
  body { color:#000; font:10pt/1.45 "DejaVu Sans",sans-serif; margin:0; }
  .kop { width:100%; border-collapse:collapse; border-bottom:2px solid #000; margin-bottom:2px; }
  .kop td { vertical-align:middle; padding-bottom:8px; }
  .kop img { height:50px; }
  .kop-teks { text-align:center; font-size:9.5pt; line-height:1.35; }
  .kop-teks b { font-size:10.5pt; }
  .garis-tipis { border-top:0.6px solid #000; margin-bottom:14px; }
  .judul { text-align:center; margin:0 0 2px; font-size:12pt; font-weight:bold; text-decoration:underline; }
  .sub { text-align:center; margin:0 0 14px; font-size:9.5pt; }
  h2 { font-size:10.5pt; margin:14px 0 6px; page-break-after:avoid; }
  h3 { font-size:10.5pt; margin:0 0 6px; }
  p { margin:0 0 6px; text-align:justify; }
  table.tabel { width:100%; border-collapse:collapse; margin-bottom:6px; }
  table.tabel th, table.tabel td { border:0.6px solid #000; padding:4px 6px; vertical-align:top; font-size:9pt; text-align:left; word-break:break-word; }
  table.tabel th { background:#E7E7E7; font-weight:bold; }
  table.tabel tr { page-break-inside:avoid; }
  /* Kepala tabel tidak boleh tertinggal sendiri di dasar halaman (dompdf mengulang thead tapi tidak menahannya dengan baris pertama). */
  table.tabel thead { display:table-row-group; }
  table.tabel thead tr { page-break-after:avoid; }
  table.identitas td:first-child { width:30%; }
  .r { text-align:right; white-space:nowrap; }
  .c { text-align:center; white-space:nowrap; }
  .kecil { font-size:8pt; }
  .isu { margin-top:18px; padding-top:12px; border-top:1.2px solid #000; }
  .isu.pertama { margin-top:0; padding-top:0; border-top:0; }
  .isu h3 { page-break-after:avoid; }
  .kaki { margin-top:16px; font-size:8.5pt; }
  /* Daftar postingan: lebar kolom tetap; baris boleh terbelah supaya kepala tabel tidak tertinggal sendiri di dasar halaman. */
  table.postingan { table-layout:fixed; }
  table.postingan tr { page-break-inside:auto; }

  table.postingan .tautan { font-size:7.5pt; color:#333; word-break:break-all; }
</style></head>
<body>
@php
  $logoPolri = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/img/logo-kapolri.png')));
  $logoSas = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/img/logo-emblem.png')));
  $zona = \App\Support\Zona::nama(); $labelZona = \App\Support\Zona::label();
  $waktu = fn ($t, $format = 'd-m-Y H.i') => $t ? $t->copy()->setTimezone($zona)->format($format).' '.$labelZona : '-';
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $nomor = fn ($isu) => 'AL-'.str_pad((string) $isu->id, 6, '0', STR_PAD_LEFT);
  $tunggal = $daftar->count() === 1;
@endphp
<table class="kop"><tr>
  <td style="width:60px"><img src="{{ $logoPolri }}" alt="Lambang Polri"></td>
  <td class="kop-teks"><b>KEPOLISIAN NEGARA REPUBLIK INDONESIA</b><br>MARKAS BESAR<br>SENTIMEN ALERT SYSTEM (SAS)</td>
  <td style="width:60px;text-align:right"><img src="{{ $logoSas }}" alt="SAS" style="height:58px"></td>
</tr></table>
<div class="garis-tipis"></div>

<p class="judul">LAPORAN DATA MEDIA SOSIAL</p>
<p class="sub">{{ $tunggal ? 'Nomor '.$nomor($daftar->first()) : $angka($daftar->count()).' data' }} · dicetak {{ $waktu(now()) }}</p>

@unless ($tunggal)
  <h2>I. Daftar data</h2>
  <p>Laporan ini memuat {{ $keterangan }}.@if ($total > $daftar->count()) Ada {{ $angka($total) }} data. Yang dimuat {{ $angka($daftar->count()) }} data teratas sesuai urutan halaman. Daftar lengkap tersedia dalam unduhan Excel.@endif</p>
  <table class="tabel" style="table-layout:fixed">
    <thead><tr><th class="c" style="width:6%">No</th><th style="width:14%">Nomor</th><th>Judul data</th><th style="width:9%;white-space:nowrap">Level</th><th style="width:22%">Wilayah</th><th class="r" style="width:12%">Postingan</th></tr></thead>
    <tbody>
    @foreach ($daftar as $i => $isu)
      <tr><td class="c">{{ $i + 1 }}</td><td style="white-space:nowrap">{{ $nomor($isu) }}</td><td>{{ $isu->judul() }}</td><td style="white-space:nowrap">{{ $isu->level->label() }}</td><td>{{ $isu->satuanWilayah?->nama ?? '-' }}</td><td class="r">{{ $angka($isu->sumber->count()) }}</td></tr>
    @endforeach
    </tbody>
  </table>
@endunless

@foreach ($daftar as $i => $isu)
  @php
    $konten = $isu->sumber;
    $sentimen = $konten->countBy(fn ($s) => $s->sentimen ?? 'belum dinilai');
  @endphp
  <div class="isu {{ $tunggal ? 'pertama' : '' }}">
    @unless ($tunggal)<h3>{{ $i + 1 }}. {{ $isu->judul() }} ({{ $nomor($isu) }})</h3>@endunless
    <h2>{{ $tunggal ? 'I.' : 'A.' }} Identitas data</h2>
    <table class="tabel identitas">
      @if ($tunggal)<tr><td>Judul</td><td><b>{{ $isu->judul() }}</b></td></tr>@endif
      <tr><td>Level</td><td>{{ $isu->level->label() }}</td></tr>
      <tr><td>Alasan level</td><td>{{ \Illuminate\Support\Str::after($isu->alasanLevel(), ': ') }}</td></tr>
      <tr><td>Wilayah</td><td>{{ $isu->satuanWilayah?->nama ?? 'Belum ditentukan' }}</td></tr>
      <tr><td>Topik / kata kunci</td><td>{{ $isu->labelTopik() }} / {{ $isu->kataKunci?->kata ?? '-' }}</td></tr>
      <tr><td>Terakhir dihitung</td><td>{{ $waktu($isu->dihitung_pada) }}</td></tr>
    </table>

    <h2>{{ $tunggal ? 'II.' : 'B.' }} Ringkasan</h2>
    <p>{{ $isu->ringkasan ?: 'Belum ada ringkasan.' }}</p>

    <h2>{{ $tunggal ? 'III.' : 'C.' }} Data postingan</h2>
    <table class="tabel">
      <thead><tr><th>Postingan</th><th class="r">Tayangan</th><th class="r">Negatif</th><th class="r">Netral</th><th class="r">Positif</th></tr></thead>
      <tbody><tr>
        <td>{{ $angka($konten->count()) }}</td>
        <td class="r">{{ $angka($konten->where('impresi_tersedia', true)->sum('impresi')) }}</td>
        <td class="r">{{ $angka($sentimen['negatif'] ?? 0) }}</td>
        <td class="r">{{ $angka($sentimen['netral'] ?? 0) }}</td>
        <td class="r">{{ $angka($sentimen['positif'] ?? 0) }}</td>
      </tr></tbody>
    </table>

    <h2>{{ $tunggal ? 'IV.' : 'D.' }} Daftar postingan{{ $konten->count() > $batas ? ' ('.$batas.' terbaru dari '.$angka($konten->count()).')' : '' }}</h2>
    @if ($konten->isEmpty())
      <p>Belum ada postingan yang terhubung dengan data ini.</p>
    @else
      <table class="tabel postingan">
        <thead><tr><th class="c" style="width:7%">No</th><th style="width:13%">Waktu</th><th style="width:19%">Platform / akun</th><th>Isi postingan</th><th class="r" style="width:13%">Tayangan</th></tr></thead>
        <tbody>
        @foreach ($konten->take($batas) as $n => $item)
          <tr>
            <td class="c">{{ $n + 1 }}</td>
            <td>{{ $item->diambil_pada?->copy()->setTimezone($zona)->format('d-m-Y') }}<br>{{ $item->diambil_pada?->copy()->setTimezone($zona)->format('H.i') }}</td>
            <td><b>{{ \App\Enums\Platform::label((string) ($item->platform->value ?? $item->platform)) }}</b><br>{{ $item->akun ?: '-' }}</td>
            <td>{{ \Illuminate\Support\Str::limit($item->teks, 220) }}@if ($item->tautanPublik())<br><span class="tautan">{{ $item->tautanPublik() }}</span>@endif</td>
            <td class="r">{{ $item->impresi_tersedia ? $angka($item->impresi) : '-' }}</td>
          </tr>
        @endforeach
        </tbody>
      </table>
    @endif
  </div>
@endforeach

<p class="kaki">Sentimen dinilai otomatis oleh sistem SAS dan dapat berubah mengikuti data terbaru. Waktu dalam {{ $labelZona }}.</p>
</body></html>
