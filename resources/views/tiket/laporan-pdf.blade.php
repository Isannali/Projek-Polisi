<!doctype html>
<html lang="id">
<head><meta charset="UTF-8"><title>Laporan {{ $tiket->nomor }}</title>
<style>
  @page { margin:15mm 16mm 17mm; }
  * { box-sizing:border-box; } body { color:#17243a; font:9.4pt/1.45 "DejaVu Sans",sans-serif; margin:0; }
  .header { border-bottom:2px solid #123b78; margin-bottom:15px; padding-bottom:10px; }.brand { border-collapse:collapse; width:100%; }.brand td { vertical-align:middle; }.brand-polri { width:67px; }.brand-senlert { text-align:right; width:124px; }.brand img.polri { height:58px; width:57px; }.brand img.senlert { height:62px; width:62px; }.brand-title { padding-left:10px; }.eyebrow { color:#59708f; font-size:9.2pt; letter-spacing:.7pt; margin:0 0 3px; text-transform:uppercase; } h1 { color:#102e5c; font-size:21.5pt; letter-spacing:.2pt; line-height:1.1; margin:0; }
  .status-card { background:#f1f6fc; border:1px solid #d6e2f1; border-left:5px solid #1765b5; border-radius:5px; margin:0 0 15px; padding:11px 12px; }.status-card table { border-collapse:collapse; width:100%; }.status-card td { vertical-align:top; }.status-caption { color:#59708f; font-size:7.8pt; letter-spacing:.5pt; margin:0 0 3px; text-transform:uppercase; }.status-name { color:#102e5c; font-size:14pt; font-weight:bold; line-height:1.2; margin:0; }.status-copy { color:#40546d; font-size:8.5pt; margin:4px 0 0; }.status-step { color:#1765b5; font-size:9.5pt; font-weight:bold; padding-left:12px; text-align:right; white-space:nowrap; }.status-step small { color:#59708f; display:block; font-size:7.6pt; font-weight:normal; margin-top:2px; }
  .info-grid { border-collapse:collapse; margin:0 0 15px; width:100%; }.info-grid td { padding:0 9px 0 0; vertical-align:top; width:33.33%; }.info-grid td + td { border-left:1px solid #dce5f0; padding-left:10px; }.info-label { color:#59708f; display:block; font-size:7.6pt; letter-spacing:.45pt; margin-bottom:2px; text-transform:uppercase; }.info-value { color:#1c2c42; font-size:9pt; font-weight:bold; }
  h2 { border-bottom:1px solid #dce5f0; color:#102e5c; font-size:11.4pt; margin:15px 0 6px; padding-bottom:4px; page-break-after:avoid; } h2 .number { color:#1765b5; margin-right:5px; }.copy { margin:0; overflow-wrap:break-word; white-space:pre-line; }.empty { background:#f8fafc; border:1px dashed #c9d5e4; border-radius:4px; color:#59708f; margin:0; padding:8px 10px; }
  .timeline { border-collapse:collapse; margin-top:1px; width:100%; }.timeline td { padding:0 0 7px; vertical-align:top; }.timeline .marker { width:26px; }.timeline .dot { background:#1765b5; border:3px solid #dbeafd; border-radius:50%; display:block; height:13px; margin:1px auto 0; width:13px; }.timeline .marker { background:url(data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGO4/fQjAAVQArJLx6kJAAAAAElFTkSuQmCC) repeat-y center top; }.timeline .marker.akhir { background:none; }.timeline .event { padding-left:7px; }.timeline .event-title { color:#1b3151; font-weight:bold; margin:0; }.timeline .event-time { color:#59708f; font-size:8.2pt; margin:1px 0 0; }.timeline .event-note { background:#f8fafc; border-left:2px solid #b9cde5; color:#40546d; font-size:8.5pt; margin:5px 0 0; padding:5px 7px; white-space:pre-line; }.footer { border-top:1px solid #dce5f0; color:#71839a; font-size:7.3pt; margin-top:14px; padding-top:6px; }
  .callout { background:#f1f6fc; border:1px solid #d6e2f1; border-left:4px solid #1765b5; border-radius:4px; margin:6px 0; padding:7px 10px; }.meta { color:#59708f; font-size:8.2pt; margin:2px 0 0; overflow-wrap:break-word; }.chip { background:#e8eef7; border-radius:8px; color:#27456e; font-size:8pt; font-weight:bold; padding:1px 7px; }.item { border:1px solid #dce5f0; border-radius:4px; margin:0 0 8px; padding:8px 10px; page-break-inside:avoid; }.item-title { font-weight:bold; margin:0; }.item p { margin:3px 0 0; overflow-wrap:break-word; }
  .bukti { border-collapse:collapse; margin:0 0 9px; page-break-inside:avoid; width:100%; }.bukti td { border:1px solid #dce5f0; padding:8px 10px; vertical-align:top; }.bukti td.foto { background:#f8fafc; text-align:center; width:225px; }.bukti img { max-height:250px; max-width:205px; }.bukti .catatan-berkas { color:#59708f; font-size:8.2pt; }
  .bar { border-collapse:collapse; width:100%; }.bar td { height:11px; padding:0; }.bar .neg { background:#dc2626; }.bar .net { background:#94a3b8; }.bar .pos { background:#16a34a; }.sentimen { border-collapse:collapse; margin:0 0 5px; width:100%; }.sentimen td { padding:2px 0; vertical-align:middle; }.sentimen td.k { color:#59708f; padding-right:8px; width:56px; }.sentimen td.n { padding-left:8px; text-align:right; width:70px; }.capture { max-height:190px; max-width:190px; }.blok { page-break-inside:avoid; }
</style></head>
<body>
@php
  $logoPolri='data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/img/logo-kapolri.png')));
  $logoSenlert='data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/img/logo-emblem.png')));
  $zona=\App\Support\Zona::nama(); $labelZona=\App\Support\Zona::label();
  $status=$tiket->status;
  $detailStatus=match($status->value) {
    'baru'=>['tahap'=>'Persiapan tiket','uraian'=>'Tiket telah dibuat dan menunggu pengiriman kepada satuan tujuan.'],
    'terkirim'=>['tahap'=>'Distribusi','uraian'=>'Tiket telah dikirim kepada satuan tujuan untuk ditindaklanjuti.'],
    'dalam_penanganan'=>['tahap'=>'Penanganan','uraian'=>'Satuan tujuan sedang menindaklanjuti aduan yang diterima.'],
    'konfirmasi_lapangan'=>['tahap'=>'Konfirmasi lapangan','uraian'=>'Penanganan dilanjutkan dengan konfirmasi kondisi di lapangan.'],
    'menunggu_validasi'=>['tahap'=>'Validasi','uraian'=>'Hasil penanganan telah diajukan dan menunggu validasi.'],
    'dikembalikan'=>['tahap'=>'Perbaikan tindak lanjut','uraian'=>'Pengajuan dikembalikan untuk dilengkapi atau ditindaklanjuti kembali.'],
    'tertangani'=>['tahap'=>'Selesai','uraian'=>'Tiket telah divalidasi dan dinyatakan tertangani.'],
    'butuh_info'=>['tahap'=>'Butuh informasi','uraian'=>'Penanganan menunggu informasi tambahan sebelum dilanjutkan.'],
    'ditolak'=>['tahap'=>'Ditolak','uraian'=>'Tiket ditolak dan tidak ditindaklanjuti sebagai penanganan.'],
    'duplikat'=>['tahap'=>'Duplikat','uraian'=>'Tiket ditandai sebagai duplikat dari tiket lain yang sudah ada.'],
    // Status baru di kemudian hari tidak boleh membuat unduhan laporan gagal.
    default=>['tahap'=>$status->label(),'uraian'=>'Status tiket: '.$status->label().'.'],
  };
  $log=$tiket->statusLog->sortBy('waktu')->values(); $pembaruan=$log->last()?->waktu ?? $tiket->created_at;
@endphp
<div class="header"><table class="brand"><tr><td class="brand-polri"><img class="polri" src="{{ $logoPolri }}" alt="Lambang MABES Polri"></td><td class="brand-title"><p class="eyebrow">MABES POLRI · SAS</p><h1>Laporan Penanganan Tiket</h1></td><td class="brand-senlert"><img class="senlert" src="{{ $logoSenlert }}" alt="SAS"></td></tr></table></div>
<div class="status-card"><table><tr><td><p class="status-caption">Status saat ini</p><p class="status-name">{{ $status->label() }}</p><p class="status-copy">{{ $detailStatus['uraian'] }}</p></td><td class="status-step">{{ $detailStatus['tahap'] }}<small>Diperbarui {{ $pembaruan->timezone($zona)->format('d/m/Y H:i') }} {{ $labelZona }}</small></td></tr></table></div>
<table class="info-grid"><tr><td><span class="info-label">Nomor tiket</span><span class="info-value">{{ $tiket->nomor }}</span></td><td><span class="info-label">Satuan tujuan</span><span class="info-value">{{ $tiket->satuanTujuan->nama }}</span></td></tr></table>
@php
  $fmt = fn ($waktu) => $waktu->timezone($zona)->format('d/m/Y H:i').' '.$labelZona;
  $tingkat = strtolower((string) $tiket->tingkat_urgensi);
  $labelPlatform = ['tiktok' => 'TikTok', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'facebook_group' => 'Facebook grup', 'youtube' => 'YouTube', 'x' => 'X', 'threads' => 'Threads', 'media_online' => 'Media online'];
  $sumber = ($tiket->isu?->sumber ?? collect())->sortByDesc('engagement')->values();
  $platform = $sumber->pluck('platform')->filter()->unique()->map(fn ($v) => $labelPlatform[$v] ?? $v)->implode(', ');
  $hasilCek = $tiket->hasilCek->sortBy('waktu')->values(); $cekAkhir = $hasilCek->last();
  $nomor = 0; $no = function () use (&$nomor) { return str_pad(++$nomor, 2, '0', STR_PAD_LEFT); };
@endphp
<table class="info-grid"><tr>
  <td><span class="info-label">Tingkat urgensi</span><span class="info-value">{{ $tingkat !== '' ? ucfirst($tingkat) : 'Belum ditetapkan' }}</span></td>
  <td><span class="info-label">Sumber</span><span class="info-value">{{ $platform ?: 'Belum ada sumber konten' }}</span></td>
  <td><span class="info-label">Batas respons</span><span class="info-value">{{ $tiket->sla_batas_at ? $fmt($tiket->sla_batas_at) : 'Belum ditetapkan' }}</span></td>
</tr></table>
<h2><span class="number">{{ $no() }}</span>Ringkasan Aduan</h2><p class="copy">{{ $tiket->isu?->ringkasan ?: $tiket->ringkasan }}</p>
@if($tiket->poin_respons !== null || $tiket->poin_penyelesaian !== null)<p class="meta">Poin respons {{ $tiket->poin_respons === null ? '—' : ($tiket->poin_respons > 0 ? '+' : '').$tiket->poin_respons }} · poin penyelesaian {{ $tiket->poin_penyelesaian === null ? '—' : ($tiket->poin_penyelesaian > 0 ? '+' : '').$tiket->poin_penyelesaian }}</p>@endif

@if($sumber->isNotEmpty() || $capture)
<h2><span class="number">{{ $no() }}</span>Postingan Sumber</h2>
@if($capture)<p style="margin:0 0 7px"><img class="capture" src="{{ $capture }}" alt="Capture postingan sumber"></p>@endif
@if($sumber->count() > 1)<p class="meta" style="margin-bottom:6px">{{ $sumber->count() }} postingan, urut dari interaksi tertinggi. Total interaksi {{ number_format($sumber->sum('engagement'), 0, ',', '.') }}.@if($sumber->count() > 3) Tiga teratas ditampilkan.@endif</p>@endif
@foreach($sumber->take(3) as $post)
<div class="item"><p class="item-title">{{ $labelPlatform[$post->platform] ?? $post->platform }}@if($post->akun) · {{ $post->akun }}@endif</p><p class="meta">{{ $post->diambil_pada?->timezone($zona)->format('d/m/Y H:i') }} {{ $labelZona }} · interaksi {{ number_format((int) $post->engagement, 0, ',', '.') }}</p>@if($post->teks)<p>{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $post->teks), 300) }}</p>@endif @if($post->tautanPublik())<p class="meta">{{ $post->tautanPublik() }}</p>@endif</div>
@endforeach
@endif

@if($tiket->disposisi->isNotEmpty())
<h2><span class="number">{{ $no() }}</span>Disposisi dan Link Penanganan</h2>
@foreach($tiket->disposisi as $d)
<div class="item"><p class="item-title">{{ $d->induk_id ? '↳ ' : '' }}{{ $d->penerima() }} <span class="chip">{{ $d->statusPantau() }}</span></p><p class="meta">{{ $d->dibuka_pada ? 'Dibuka '.($d->nama_petugas ? 'oleh '.$d->nama_petugas.' ('.$d->nrp.') ' : '').$fmt($d->dibuka_pada) : 'Belum dibuka' }} · {{ $d->bukti->count() }} bukti</p>@if($d->instruksi)<p>Instruksi: {{ $d->instruksi }}</p>@endif</div>
@endforeach
@endif

<h2><span class="number">{{ $no() }}</span>Laporan Penanganan Personil dan Hasil Cek</h2>
<div class="item"><p class="item-title">{{ $tiket->disposisi->isNotEmpty() ? 'Ditangani lewat link: '.$tiket->disposisi->map->penerima()->join(', ') : 'Belum ada penanganan lewat link' }}@if($cekAkhir) <span class="chip">Hasil cek: {{ \App\Models\HasilCek::LABEL[$cekAkhir->hasil] ?? $cekAkhir->hasil }}</span>@endif</p><p class="meta">{{ $tiket->satuanTujuan->nama }}@if($cekAkhir) · dicatat {{ $fmt($cekAkhir->waktu) }}@endif</p></div>
@if(! $cekAkhir)<p class="empty">Belum ada hasil cek lapangan yang dicatat pada tiket ini.</p>
@else
<div class="callout">Hasil cek terakhir: <b>{{ \App\Models\HasilCek::LABEL[$cekAkhir->hasil] ?? $cekAkhir->hasil }}</b>@if($cekAkhir->alasan)<br>{{ $cekAkhir->alasan }}@endif</div>
@if($hasilCek->count() > 1)
<div class="blok"><p class="meta" style="margin:6px 0 3px">Riwayat hasil cek</p>
@include('tiket._garis-waktu', ['butir' => $hasilCek->map(fn ($c) => ['judul' => \App\Models\HasilCek::LABEL[$c->hasil] ?? $c->hasil, 'waktu' => $fmt($c->waktu).($c->nama_pencatat ? ' · '.$c->nama_pencatat.($c->nrp_pencatat ? ' ('.$c->nrp_pencatat.')' : '') : ''), 'catatan' => $c->alasan])])
</div>
@endif
@endif

<h2><span class="number">{{ $no() }}</span>Bukti Penanganan</h2>
@forelse($tiket->bukti->sortBy('waktu') as $bukti)
@php $gambar = $foto[$bukti->id] ?? null; @endphp
<table class="bukti"><tr>
  @if($bukti->berkas_path)<td class="foto">@if($gambar)<img src="{{ $gambar }}" alt="Bukti foto {{ $bukti->id }}">@else<span class="catatan-berkas">{{ $bukti->jenis === 'video' ? 'Berkas video, tidak dapat ditampilkan di PDF. Buka di halaman tiket.' : ($bukti->jenis === 'dokumen' ? 'Berkas dokumen, tidak dapat ditampilkan di PDF. Unduh dari halaman tiket.' : 'Foto tidak dapat dimuat.') }}</span>@endif</td>@endif
  <td><p class="item-title">{{ $bukti->tahap === 'penyelesaian' ? 'Penyelesaian' : 'Respons awal' }} · {{ ucfirst($bukti->jenis) }}</p><p class="meta">{{ $fmt($bukti->waktu) }}</p>
    @if($bukti->tindakan)<p>Tindakan: {{ config('ews.jenis_tindakan')[$bukti->tindakan] ?? $bukti->tindakan }}</p>@endif
    @if($bukti->komentar)<p>Komentar: “{{ $bukti->komentar }}”</p>@endif
    @if($bukti->disposisi)<p class="meta">Lewat link · {{ $bukti->disposisi->penerima() }}{{ $bukti->nama_pengunggah ? ' · '.$bukti->nama_pengunggah.($bukti->nrp_pengunggah ? ' ('.$bukti->nrp_pengunggah.')' : '') : '' }}</p>@endif
    @foreach($bukti->daftarTautan() as $tautan)<p class="meta">Tautan {{ \App\Models\TiketBukti::labelTautan($tautan) }}: {{ $tautan }}</p>@endforeach
  </td>
</tr></table>
@empty<p class="empty">Belum ada bukti atau tautan publikasi.</p>@endforelse

@php
  $kejadian = collect([['t' => $tiket->created_at, 'judul' => 'Tiket dibuat', 'catatan' => $tiket->nomor]])
    ->merge($log->map(fn ($i) => ['t' => $i->waktu, 'judul' => $i->ke->label(), 'catatan' => $i->catatan]))
    ->merge($tiket->perintah->map(fn ($p) => ['t' => $p->created_at, 'judul' => 'Perintah ke '.(\App\Enums\FungsiPolres::tryFrom($p->fungsi)?->labelUntuk($tiket->satuanTujuan->jenis) ?? $p->fungsi), 'catatan' => $p->selesai_pada ? 'Selesai' : 'Menunggu']))
    ->sortBy('t')->values()->map(fn ($k) => ['judul' => $k['judul'], 'waktu' => $fmt($k['t']), 'catatan' => $k['catatan']]);
@endphp
<div class="blok"><h2><span class="number">{{ $no() }}</span>Riwayat Penanganan</h2>
@include('tiket._garis-waktu', ['butir' => $kejadian])</div>

<h2><span class="number">{{ $no() }}</span>Sentimen Sebelum dan Sesudah Tiket Dibuat</h2>
@if($sentimen)
<table class="sentimen">@foreach(['sebelum' => 'Sebelum', 'sesudah' => 'Sesudah'] as $kunci => $label)<tr><td class="k">{{ $label }}</td><td><table class="bar"><tr>@foreach(['negatif' => 'neg', 'netral' => 'net', 'positif' => 'pos'] as $nilai => $kelas)@if($sentimen[$kunci][$nilai] > 0)<td class="{{ $kelas }}" style="width:{{ $sentimen[$kunci][$nilai] }}%"></td>@endif @endforeach</tr></table></td><td class="n">{{ $sentimen[$kunci]['jumlah'] }} konten</td></tr><tr><td></td><td class="meta" colspan="2">Negatif {{ $sentimen[$kunci]['negatif'] }}% · netral {{ $sentimen[$kunci]['netral'] }}% · positif {{ $sentimen[$kunci]['positif'] }}%</td></tr>@endforeach</table>
<p class="meta">Jumlah konten yang sudah dinilai pada masing-masing periode.</p>
@else<p class="empty">Belum ada data sentimen pada kedua sisi waktu pembuatan tiket.</p>@endif
<p class="footer">Laporan dibuat oleh sistem SAS · Dicetak {{ now($zona)->format('d/m/Y H:i') }} {{ $labelZona }}</p>
</body></html>
