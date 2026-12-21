<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
  body { font-family: "DejaVu Serif", serif; font-size: 11px; color: #0f172a; }
  h1 { font-size: 16px; margin: 12px 0 4px; text-align: center; }
  h2 { font-size: 12px; margin: 14px 0 6px; border-bottom: 1px solid #111827; padding-bottom: 3px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { text-align: left; padding: 4px 6px; border: 1px solid #64748b; }
  th { background: #f2f5fa; font-size: 10px; }
  .num { text-align: right; }
  .kop { width: 100%; border: 0; border-bottom: 3px double #111827; padding-bottom: 8px; }
  .kop td { border: 0; text-align: center; font-size: 10px; line-height: 1.4; }
  .kop img { max-width: 52px; max-height: 52px; }
  .stamp { text-align: right; font-size: 9px; margin: 8px 0; }
  .draft { text-align: center; font-size: 9px; letter-spacing: 1px; font-weight: bold; margin-top: 12px; }
</style>
</head>
<body>
  <table class="kop"><tr>
    <td style="width:60px"><img src="{{ public_path('assets/img/logo-polri.png') }}" alt="Lambang Polri"></td>
    <td><strong>KEPOLISIAN NEGARA REPUBLIK INDONESIA</strong><br><strong>MARKAS BESAR</strong><br>Pusat Data dan Informasi</td>
    <td style="width:70px"><img src="{{ public_path('assets/img/logo-emblem.png') }}" alt="SAS"></td>
  </tr></table>
  <div class="stamp">DRAF · BELUM DITANDATANGANI</div>
  <h1>LAPORAN BULANAN<br>Penanganan Tiket dan Sentimen Publik</h1>
  <div style="text-align:center">Periode: {{ $periode->locale('id')->translatedFormat('F Y') }} · Wilayah Mabes Polri</div>

  <h2>Ringkasan pelaksanaan</h2>
  <table>
    <tr><th>Uraian</th><th class="num">Jumlah</th></tr>
    <tr><td>Postingan terpantau</td><td class="num">{{ number_format($data['konten_terkumpul'] ?? 0, 0, ',', '.') }}</td></tr>
    <tr><td>Tayangan tercatat ({{ number_format($data['post_bertayangan'] ?? 0, 0, ',', '.') }} postingan)</td><td class="num">{{ isset($data['jumlah_tayangan']) ? number_format($data['jumlah_tayangan'], 0, ',', '.') : '—' }}</td></tr>
    <tr><td>Tiket dibuat</td><td class="num">{{ number_format($data['tiket_dibuat'], 0, ',', '.') }}</td></tr>
    <tr><td>Tiket dikirim ke satuan</td><td class="num">{{ number_format($data['tiket_dikirim'], 0, ',', '.') }}</td></tr>
    <tr><td>Tiket tertangani</td><td class="num">{{ number_format($data['tiket_tertangani'], 0, ',', '.') }}</td></tr>
  </table>

  <h2>Data per level</h2>
  <table>
    <tr><th>Level</th><th class="num">Jumlah data</th></tr>
    @foreach ($data['isu_per_level'] as $level => $jumlah)
      <tr><td>{{ ucfirst($level) }}</td><td class="num">{{ $jumlah }}</td></tr>
    @endforeach
  </table>

  @if (isset($data['isu_per_jenis']))
    <h2>Data internal dan eksternal</h2>
    <table>
      <tr><th>Jenis</th><th class="num">Jumlah data</th></tr>
      <tr><td>Internal</td><td class="num">{{ $data['isu_per_jenis']['internal'] }}</td></tr>
      <tr><td>Eksternal</td><td class="num">{{ $data['isu_per_jenis']['eksternal'] }}</td></tr>
    </table>
  @endif

  <h2>Data per kata kunci dan level</h2>
  <table>
    <tr><th>Kata kunci</th><th>Level</th><th class="num">Jumlah</th></tr>
    @forelse ($data['isu_per_kata'] as $baris)
      <tr><td>{{ $baris['kata'] }}</td><td>{{ ucfirst($baris['level']) }}</td><td class="num">{{ $baris['jumlah'] }}</td></tr>
    @empty
      <tr><td colspan="3">Tidak ada data pada periode ini.</td></tr>
    @endforelse
  </table>

  <h2>Sentimen dan topik</h2>
  <table>
    <tr><th>Sentimen</th><th class="num">Konten</th><th class="num">Postingan dengan tayangan</th><th class="num">Tayangan tercatat</th></tr>
    @foreach (['positif' => 'Positif', 'netral' => 'Netral', 'negatif' => 'Negatif'] as $kunci => $label)
      @php($tayanganSentimen = $data['tayangan_per_sentimen'][$kunci] ?? null)
      <tr><td>{{ $label }}</td><td class="num">{{ number_format($data['sentimen'][$kunci], 0, ',', '.') }}</td><td class="num">{{ number_format($tayanganSentimen['post_bertayangan'] ?? 0, 0, ',', '.') }}</td><td class="num">{{ isset($tayanganSentimen['tayangan']) ? number_format($tayanganSentimen['tayangan'], 0, ',', '.') : '—' }}</td></tr>
    @endforeach
  </table>
  <p>Tayangan menjumlahkan nilai yang dilaporkan platform. Postingan tanpa angka tayangan tidak dihitung sebagai nol.</p>
  <p>Sentimen ini dinilai otomatis dari data saat rekap disusun, {{ now(\App\Support\Zona::nama())->locale('id')->translatedFormat('d M Y, H.i') }} {{ \App\Support\Zona::label() }}.</p>
  <table style="margin-top:8px;">
    <tr><th>Topik utama</th><th class="num">Konten</th></tr>
    @forelse ($data['topik_utama'] as $topik => $jumlah)
      <tr><td>{{ ucfirst(str_replace("_", " ", $topik)) }}</td><td class="num">{{ $jumlah }}</td></tr>
    @empty
      <tr><td colspan="2">Tidak ada konten pada periode ini.</td></tr>
    @endforelse
  </table>

  @php($ambil = $data['pengambilan'] ?? null)
  @if ($ambil)
  <h2>Performa SAS</h2>
  <table>
    <tr><th>Uraian</th><th class="num">Jumlah</th></tr>
    <tr><td>Pengambilan data dijalankan</td><td class="num">{{ number_format($ambil['total'], 0, ',', '.') }}</td></tr>
    <tr><td>Berhasil penuh / sebagian / gagal</td><td class="num">{{ $ambil['berhasil'] }} / {{ $ambil['sebagian'] }} / {{ $ambil['gagal'] }}</td></tr>
    @foreach ($data['konten_per_platform'] ?? [] as $platform => $jumlah)
      <tr><td>Postingan dari {{ \App\Enums\Platform::label($platform) }}</td><td class="num">{{ number_format($jumlah, 0, ',', '.') }}</td></tr>
    @endforeach
    <tr><td>Tiket terlambat penanganan</td><td class="num">{{ number_format($data['tiket_terlambat'] ?? 0, 0, ',', '.') }}</td></tr>
  </table>
  @endif

  <h2>Analisa</h2>
  @foreach ($data['analisa'] ?? \App\Services\Rekap\RekapBulanan::analisa($data) as $kalimat)
    <p>{{ $kalimat }}</p>
  @endforeach

  <div class="draft">DRAF · BELUM DITANDATANGANI</div>
</body>
</html>
