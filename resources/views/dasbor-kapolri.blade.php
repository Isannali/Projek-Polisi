@extends('layouts.app')

@section('judul', 'Ringkasan nasional')
@section('gaya-c', '1')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush

@section('isi')
@php
  $bolehAlarm = auth()->user()->punyaHak(\App\Enums\Hak::MenuAlarm);
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $aktifPolda = $poldas->filter(fn ($p) => $p['isu_prioritas'] + $p['tiket_aktif'] + $p['terlambat'] > 0);
  $nolPolda = $poldas->diffKeys($aktifPolda);
  $idPolda = \App\Models\Satuan::query()->where('jenis', 'polda')->pluck('id', 'nama'); // WebController tidak mengirim id Polda
  $putus = [
    ['Terlambat penanganan', $ringkas['terlambat'], 'tiket aktif lewat batas respons', '/eskalasi', 'Lihat tiket ini', 'is-merah'],
    ['Data menunggu verifikasi', $ringkas['menunggu_verifikasi'], 'data belum diperiksa operator', $bolehAlarm ? '/alarm?verifikasi=menunggu' : null, 'Buka Sentimen', 'is-oranye'],
    ['Tiket menunggu validasi', $ringkas['menunggu_validasi'], 'hasil penanganan menunggu pemeriksaan', '/tiket?status=menunggu_validasi', 'Lihat tiket ini', 'is-oranye'],
    ['Data Tinggi dan Kritis', $ringkas['isu_prioritas'], 'data prioritas dalam wilayah Anda, semua status', $bolehAlarm ? '/alarm?level=kritis,tinggi&verifikasi=semua' : null, 'Lihat datanya', 'is-oranye'],
  ];
@endphp

<section aria-labelledby="kapolri-ringkasan">
  <h2 id="kapolri-ringkasan" class="fd-rt">Perlu keputusan · seluruh Indonesia</h2>
  <p class="pc-catatan">Angka yang perlu ditindak lebih dulu, dihitung dari semua Polda.</p>
  <div class="pc-putus">
    @foreach ($putus as [$label, $nilai, $arti, $tautan, $aksi, $warna])
      <{{ $tautan ? 'a' : 'div' }} class="fd-card pc-putus-item {{ $nilai ? $warna : 'is-nol' }}" @if ($tautan) href="{{ $tautan }}" @endif><span>{{ $label }}</span><strong>{{ $angka($nilai) }}</strong><small>{{ $arti }}</small>@if ($tautan)<em>{{ $aksi }}</em>@endif</{{ $tautan ? 'a' : 'div' }}>
    @endforeach
  </div>
  <p class="pc-catatan">Total {{ $angka($ringkas['tiket_aktif']) }} tiket aktif belum selesai di seluruh Polda. <a href="/tiket?status=aktif">Buka semua tiket</a></p>
</section>

<section class="fd-card pc-card" aria-labelledby="kapolri-polda">
  <div class="pc-kepala"><div><h2 id="kapolri-polda">Pantauan per Polda</h2><p>Angka data prioritas dan tiket aktif sudah termasuk satuan di bawah Polda. Polda dengan tiket terlambat terbanyak ada di atas. Pilih Polda untuk melihat Polres-nya.</p></div></div>
  @php
    $baris = fn ($polda) => '<tr><th scope="row"><a href="/dasbor/kapolri/polda/'.(int) ($idPolda[$polda['nama']] ?? 0).'" aria-label="Lihat rincian Polres di '.e($polda['nama']).'">'.e($polda['nama']).'</a></th><td class="num" data-label="Data prioritas">'.number_format($polda['isu_prioritas'], 0, ',', '.').'</td><td class="num" data-label="Tiket aktif">'.number_format($polda['tiket_aktif'], 0, ',', '.').'</td><td class="num'.($polda['terlambat'] ? ' is-merah' : '').'" data-label="Terlambat penanganan">'.number_format($polda['terlambat'], 0, ',', '.').'</td></tr>';
    $kepala = '<tr><th scope="col">Polda</th><th scope="col" class="num">Data prioritas</th><th scope="col" class="num">Tiket aktif</th><th scope="col" class="num">Terlambat penanganan</th></tr>';
  @endphp
  <table class="pc-tabel"><thead>{!! $kepala !!}</thead><tbody>
  @forelse ($aktifPolda as $polda)
    {!! $baris($polda) !!}
  @empty
    <tr><td colspan="4" class="pc-kosong">{{ $poldas->isEmpty() ? 'Data Polda belum tersedia.' : 'Semua '.$poldas->count().' Polda belum punya data prioritas atau tiket aktif.' }} Angka muncul saat pemantauan menemukan data Tinggi atau Kritis dan tiket dikirim ke Polda.</td></tr>
  @endforelse
  </tbody>
  @if ($poldas->isNotEmpty())<tfoot><tr><th scope="row">Total {{ $poldas->count() }} Polda</th><td class="num" data-label="Data prioritas">{{ $angka($poldas->sum('isu_prioritas')) }}</td><td class="num" data-label="Tiket aktif">{{ $angka($poldas->sum('tiket_aktif')) }}</td><td class="num" data-label="Terlambat penanganan">{{ $angka($poldas->sum('terlambat')) }}</td></tr></tfoot>@endif
  </table>
  @if ($nolPolda->isNotEmpty())
    <details class="pc-lagi"><summary>Tampilkan semua ({{ $poldas->count() }}): {{ $nolPolda->count() }} Polda lain angkanya nol</summary>
      <table class="pc-tabel"><thead class="fd-sr">{!! $kepala !!}</thead><tbody>@foreach ($nolPolda as $polda){!! $baris($polda) !!}@endforeach</tbody></table>
    </details>
  @endif
</section>

<div class="pc-dua">
  <section class="fd-card pc-card" aria-labelledby="kapolri-tiket">
    <div class="pc-kepala"><div><h2 id="kapolri-tiket">Tiket yang perlu dipantau</h2><p>Yang terlambat di atas, lalu yang batas waktunya paling dekat.</p></div><a class="fd-btn-outline" href="/tiket?status=aktif">Buka semua tiket</a></div>
    <ul class="pc-daftar">
    @forelse ($tikets as $tiket)
      @php($lewat = $tiket->sla_batas_at?->isPast())
      <li><a href="/tiket/{{ $tiket->id }}"><b class="fd-n">{{ $tiket->nomor }}</b> {{ \Illuminate\Support\Str::limit($tiket->ringkasan, 100) }}</a><span>{{ $tiket->satuanTujuan?->nama ?? 'Satuan tidak tersedia' }} · {{ $tiket->status->label() }} · <span class="{{ $lewat ? 'is-merah' : '' }}">{{ $lewat ? 'lewat ' : 'batas ' }}{{ $tiket->sla_batas_at?->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y, H:i') ?? 'tanpa batas penanganan' }}</span></span></li>
    @empty
      <li class="pc-kosong">Tidak ada tiket aktif. Tiket dibuat Mabes dari sentimen yang sudah diverifikasi. @if ($bolehAlarm)<a href="/alarm">Lihat sentimen</a>@endif</li>
    @endforelse
    </ul>
  </section>

  <section class="fd-card pc-card" aria-labelledby="kapolri-isu">
    <div class="pc-kepala"><div><h2 id="kapolri-isu">Data prioritas terbaru</h2><p>Tinggi dan Kritis dari seluruh wilayah.</p></div>@if ($bolehAlarm)<a class="fd-btn-outline" href="/alarm">Buka antrean</a>@endif</div>
    <ul class="pc-daftar">
    @forelse ($isu as $item)
      <li><{{ $bolehAlarm ? 'a' : 'b' }} @if ($bolehAlarm) href="/alarm?verifikasi={{ $item->status_verifikasi->value }}&id={{ $item->id }}" @endif>{{ \Illuminate\Support\Str::limit($item->judul(), 100) }}</{{ $bolehAlarm ? 'a' : 'b' }}><span><span class="pc-level lvl-{{ $item->level->value }}">{{ $item->level->label() }}</span> {{ $item->satuanWilayah?->nama ?? 'Wilayah belum ditentukan' }} · {{ $item->status_verifikasi->label() }}@if ($item->topik()) · {{ $item->labelTopik() }}@endif</span></li>
    @empty
      <li class="pc-kosong">Belum ada data Tinggi atau Kritis. Data masuk di sini otomatis dari pemantauan tiap jam. @if ($bolehAlarm)<a href="/alarm">Buka Sentimen</a>@endif</li>
    @endforelse
    </ul>
  </section>
</div>
@endsection
