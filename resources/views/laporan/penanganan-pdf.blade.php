<!doctype html>
<html lang="id">
<head><meta charset="UTF-8"><title>{{ $hasil['judul'] }}</title>
<style>
  @page { margin:12mm 10mm 14mm; }
  * { box-sizing:border-box; } body { color:#17243a; font:8.5pt/1.25 "DejaVu Sans",sans-serif; margin:0; }
  .header { border-bottom:2px solid #123b78; margin-bottom:10px; padding-bottom:8px; }.brand { border-collapse:collapse; width:100%; }.brand td { vertical-align:middle; }.brand-polri { width:60px; }.brand-senlert { text-align:right; width:110px; }.brand img.polri { height:50px; width:49px; }.brand img.senlert { height:50px; width:50px; }.brand-title { padding-left:10px; }.eyebrow { color:#59708f; font-size:8.5pt; letter-spacing:.7pt; margin:0 0 3px; text-transform:uppercase; } h1 { color:#102e5c; font-size:16pt; line-height:1.15; margin:0; }
  .meta { color:#40546d; font-size:8.5pt; margin:0 0 3px; }
  .ringkasan { border-collapse:collapse; margin:8px 0 10px; width:100%; }.ringkasan td { background:#f1f6fc; border:1px solid #d6e2f1; padding:5px 6px; text-align:center; }.ringkasan .cap { color:#59708f; display:block; font-size:7pt; text-transform:uppercase; }.ringkasan .num { color:#102e5c; font-size:13pt; font-weight:bold; }
  table.data { border-collapse:collapse; table-layout:fixed; width:100%; }
  table.data th { background:#123b78; border:1px solid #123b78; color:#fff; font-size:7.8pt; padding:4px 3px; text-align:left; }
  table.data td { border:1px solid #d6e2f1; font-size:7.8pt; line-height:1.25; padding:3px 4px; vertical-align:top; word-wrap:break-word; overflow-wrap:break-word; }
  thead { display:table-header-group; } tr { page-break-inside:avoid; }
  .judul { font-weight:bold; } .isi { color:#40546d; font-size:7pt; margin-top:1px; }
  .lv-kritis { background:#fde2e2; color:#9b1c1c; } .lv-tinggi { background:#ffe9d0; color:#9a4a00; } .lv-sedang { background:#fff6c9; color:#7a6200; } .lv-rendah { background:#e3edf8; color:#3c556f; }
  .tengah { text-align:center; } .kosong { color:#59708f; padding:10px; text-align:center; } .catatan { background:#fff6c9; border:1px solid #e8d77a; margin:0 0 8px; padding:5px 8px; }
  a { color:#1765b5; } .tautan div { margin-bottom:2px; }
  .footer { border-top:1px solid #dce5f0; color:#71839a; font-size:7.3pt; margin-top:10px; padding-top:5px; }
</style></head>
<body>
@php
  $logoPolri='data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/img/logo-kapolri.png')));
  $logoSenlert='data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/img/logo-emblem.png')));
  $zona=\App\Support\Zona::nama(); $labelZona=\App\Support\Zona::label();
  $r=$hasil['ringkasan'];
@endphp
@empty($mulai)
<div class="header"><table class="brand"><tr><td class="brand-polri"><img class="polri" src="{{ $logoPolri }}" alt="Lambang MABES Polri"></td><td class="brand-title"><p class="eyebrow">MABES POLRI · SAS</p><h1>{{ $hasil['judul'] }}</h1></td><td class="brand-senlert"><img class="senlert" src="{{ $logoSenlert }}" alt="SAS"></td></tr></table></div>
@if($hasil['filter_teks'] !== '')<p class="meta">Filter: {{ $hasil['filter_teks'] }}</p>@endif
<p class="meta">Dicetak {{ now($zona)->format('d/m/Y H:i') }} {{ $labelZona }}</p>
<table class="ringkasan"><tr>
  <td><span class="cap">Total</span><span class="num">{{ $r['total'] }}</span></td>
  <td><span class="cap">Kritis</span><span class="num">{{ $r['per_level']['kritis'] }}</span></td>
  <td><span class="cap">Tinggi</span><span class="num">{{ $r['per_level']['tinggi'] }}</span></td>
  <td><span class="cap">Sedang</span><span class="num">{{ $r['per_level']['sedang'] }}</span></td>
  <td><span class="cap">Rendah</span><span class="num">{{ $r['per_level']['rendah'] }}</span></td>
  <td><span class="cap">Sudah ditangani</span><span class="num">{{ $r['sudah'] }}</span></td>
  <td><span class="cap">Belum ditangani</span><span class="num">{{ $r['belum'] }}</span></td>
</tr></table>
@if($hasil['terpotong'])<p class="catatan">PDF dibatasi {{ number_format(\App\Services\Ekspor\EksporExcel::BATAS_BARIS, 0, ',', '.') }} baris pertama. Persempit periode atau filter untuk melihat sisanya.</p>@endif
@endempty
<table class="data">
<thead><tr><th style="width:4%">No</th><th style="width:8%">Waktu</th><th style="width:9%">Wilayah</th><th style="width:6%">Platform</th><th style="width:8%">Akun</th><th style="width:23%">Judul / isi</th><th style="width:6%">Level</th><th style="width:16%">Uraian hasil pemantauan</th><th style="width:11%">Status</th><th style="width:9%">Tautan</th></tr></thead>
<tbody>
@forelse($potongan ?? $hasil['baris'] as $b)
<tr>
  <td class="tengah">{{ ($mulai ?? 0) + $loop->iteration }}</td>
  <td>{{ $b['waktu']->locale('id')->translatedFormat('d M Y H.i') }}</td>
  <td>{{ $b['wilayah'] }}</td>
  <td>{{ $b['platform'] }}</td>
  <td>{{ $b['akun'] }}</td>
  <td><div class="judul">{{ $b['judul'] }}</div><div class="isi">{{ $b['isi'] }}</div></td>
  <td class="tengah lv-{{ $b['level']->value }}">{{ $b['level']->label() }}</td>
  <td>{{ $b['uraian'] }}</td>
  <td>{{ $b['status'] }}</td>
  <td class="tautan">
    @if($b['tautan_postingan'])<div><a href="{{ $b['tautan_postingan'] }}">Postingan</a></div>@endif
    @if($b['tautan_komentar'])<div><a href="{{ $b['tautan_komentar'] }}">Komentar</a></div>@endif
    @if($b['screenshot_url'])<div><a href="{{ $b['screenshot_url'] }}">Screenshot ({{ $b['jumlah_screenshot'] }})</a></div>@endif
  </td>
</tr>
@empty
<tr><td colspan="10" class="kosong">Tidak ada sentimen pada periode dan filter ini.</td></tr>
@endforelse
</tbody></table>
@if($akhir ?? true)<p class="footer">Sumber: SAS (Sentimen Alert Sistem).</p>@endif
</body></html>
