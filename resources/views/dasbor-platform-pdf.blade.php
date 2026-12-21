<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Jumlah konten per platform · SAS</title>
<style>
  @page { margin: 18mm; }
  * { box-sizing: border-box; }
  body { margin: 0; color: #17243a; font: 10pt/1.5 "DejaVu Sans", sans-serif; }
  h1 { margin: 0; color: #102e5c; font-size: 18pt; }
  .eyebrow { margin: 0 0 4px; color: #59708f; font-size: 8pt; letter-spacing: .08em; text-transform: uppercase; }
  .header { margin-bottom: 18px; padding-bottom: 10px; border-bottom: 2px solid #123b78; }
  .meta { margin: 0 0 14px; color: #334155; }
  table { width: 100%; border-collapse: collapse; }
  th, td { padding: 8px 10px; border-bottom: 1px solid #dce5f0; text-align: left; }
  th { background: #f1f6fc; color: #102e5c; font-size: 8pt; text-transform: uppercase; }
  .number { text-align: right; font-variant-numeric: tabular-nums; }
  .total { margin-top: 14px; color: #334155; }
  .footer { margin-top: 22px; padding-top: 8px; border-top: 1px solid #dce5f0; color: #59708f; font-size: 8pt; }
</style>
</head>
<body>
<header class="header">
  <p class="eyebrow">SAS · Laporan gabungan</p>
  <h1>Jumlah konten per platform</h1>
</header>
<p class="meta"><strong>Wilayah:</strong> {{ $cakupan }}<br><strong>Periode:</strong> {{ $periode }}<br><strong>Data per:</strong> {{ $dataPer ? $dataPer->copy()->setTimezone($zona)->locale('id')->translatedFormat('d M Y, H.i').' '.$labelZona : 'Belum ada data' }}</p>
<table>
  <thead><tr><th>Platform</th><th class="number">Jumlah konten</th></tr></thead>
  <tbody>
  @forelse ($platform as $item)
    <tr><td>{{ $item['nama'] }}</td><td class="number">{{ number_format($item['jumlah'], 0, ',', '.') }}</td></tr>
  @empty
    <tr><td colspan="2">Belum ada konten pada periode ini.</td></tr>
  @endforelse
  </tbody>
</table>
<p class="total"><strong>Total konten:</strong> {{ number_format($platform->sum('jumlah'), 0, ',', '.') }}<br><strong>Kaitan postingan dengan data:</strong> {{ number_format($jumlahMention, 0, ',', '.') }}</p>
<p class="footer">Laporan dibuat oleh SAS · Dicetak {{ now($zona)->format('d/m/Y H:i') }} {{ $labelZona }}</p>
</body>
</html>
