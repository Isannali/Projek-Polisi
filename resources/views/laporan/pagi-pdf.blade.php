<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan pagi {{ $sampai->format('d/m/Y') }}</title>
<style>
  @page { margin: 22px 26px; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 8.4pt; color: #1f2937; }
  h1 { margin: 0; font-size: 15pt; color: #7f1d1d; }
  .sub { margin: 4px 0 14px; color: #4b5563; }
  h2 { margin: 16px 0 6px; font-size: 11pt; }
  table { width: 100%; border-collapse: collapse; }
  th { background: #1e3a8a; color: #fff; padding: 6px; font-size: 8pt; text-align: left; }
  td { padding: 6px; vertical-align: top; border-bottom: 1px solid #d1d5db; word-wrap: break-word; }
  tr { page-break-inside: avoid; }
  .r { text-align: right; white-space: nowrap; }
  .tautan { font-size: 7pt; color: #1d4ed8; word-break: break-all; }
  .kosong { padding: 14px; color: #6b7280; }
  .kaki { margin-top: 12px; font-size: 7pt; color: #6b7280; }
</style>
</head>
<body>
@php($nama = $cakupan->jenis === 'mabes' ? 'Seluruh wilayah (Mabes Polri)' : $cakupan->nama)
<h1>LAPORAN PAGI · POSTINGAN VIRAL DAN BERPOTENSI VIRAL</h1>
<div class="sub">{{ $nama }} · 24 jam sampai {{ $sampai->locale('id')->translatedFormat('d F Y, H.i') }} WIB</div>
@foreach (['viral' => 'Sudah viral', 'potensi' => 'Berpotensi viral (naik cepat)'] as $kunci => $judul)
  <h2>{{ $judul }} ({{ $$kunci->count() }})</h2>
  <table>
    <thead><tr><th style="width:18px">No</th><th style="width:110px">Akun / platform</th><th>Isi postingan</th><th style="width:110px">Wilayah</th><th class="r" style="width:70px">Interaksi</th><th class="r" style="width:70px">Tayangan</th><th style="width:150px">Tautan</th></tr></thead>
    <tbody>
    @forelse ($$kunci as $i => $b)
      <tr>
        <td>{{ $i + 1 }}</td>
        <td>{{ $b['akun'] }}<br>{{ $b['platform'] }} · {{ $b['waktu'] }}</td>
        <td>{{ $b['teks'] }}@if ($b['level'])<br><b>Level {{ $b['level'] }}</b>@endif @if ($b['sentimen']) · {{ ucfirst($b['sentimen']) }}@endif</td>
        <td>{{ $b['wilayah'] }}</td>
        <td class="r">{{ number_format($b['interaksi'], 0, ',', '.') }}</td>
        <td class="r">{{ $b['tayangan'] === null ? '—' : number_format($b['tayangan'], 0, ',', '.') }}</td>
        <td class="tautan">@if ($b['tautan'])<a href="{{ $b['tautan'] }}" style="color:#1d4ed8">{{ $b['tautan'] }}</a>@else—@endif</td>
      </tr>
    @empty
      <tr><td colspan="7" class="kosong">Tidak ada postingan pada bagian ini.</td></tr>
    @endforelse
    </tbody>
  </table>
@endforeach
<p class="kaki">Viral = interaksi mencapai batas Tinggi atau tayangan di atas batas Kritis. Berpotensi viral = angkanya naik cepat saat dicek ulang. Dibuat otomatis oleh SAS.</p>
</body>
</html>
