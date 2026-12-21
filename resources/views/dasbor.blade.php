<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Topik — SAS</title>
<link rel="icon" type="image/png" href="/assets/img/logo-emblem.png?v={{ filemtime(public_path('assets/img/logo-emblem.png')) }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&amp;family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700;9..40,800;9..40,900&amp;family=JetBrains+Mono:wght@500;600;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/token-dasar.css?v={{ filemtime(public_path('assets/css/token-dasar.css')) }}">
<link rel="stylesheet" href="/assets/css/tokens.css?v={{ filemtime(public_path('assets/css/tokens.css')) }}">
<link rel="stylesheet" href="/assets/css/dashboard.css?v={{ filemtime(public_path('assets/css/dashboard.css')) }}">
<link rel="stylesheet" href="/assets/css/theme-shared.css?v={{ filemtime(public_path('assets/css/theme-shared.css')) }}">
<link rel="stylesheet" href="/assets/css/mobile.css?v={{ filemtime(public_path('assets/css/mobile.css')) }}">
<link rel="stylesheet" href="/assets/css/overview.css?v={{ filemtime(public_path('assets/css/overview.css')) }}">
<link rel="stylesheet" href="/assets/css/form.css?v={{ filemtime(public_path('assets/css/form.css')) }}">
<link rel="stylesheet" href="/assets/css/gaya-c.css?v={{ filemtime(public_path('assets/css/gaya-c.css')) }}">
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
</head>
<body class="app-body">
@php
  use App\Services\Topik\FeedTopik;
  use App\Support\Rentang;
  $pengguna = auth()->user();
  $bolehPeta = $pengguna->punyaHak(\App\Enums\Hak::MenuPeta);
  $bolehIsu = $pengguna->punyaHak(\App\Enums\Hak::MenuIsu);
  $bolehAlarm = $pengguna->punyaHak(\App\Enums\Hak::MenuAlarm);

  // Parameter aktif; satu-satunya sumber untuk tautan, chip, dan formulir.
  $param = array_filter([
    'q' => $f['q'], 'level' => \App\Support\Pilihan::teks($f['level']), 'wilayah' => $f['wilayahId'], 'rentang' => $f['dari'] || $f['sampai'] ? null : $rentang, 'dari' => $f['dari'], 'sampai' => $f['sampai'],
    'urut' => $urut !== 'terbaru' ? $urut : null, 'platform' => $f['platform'], 'kategori' => $f['kategori'], 'jenis' => $f['jenis'],
  ], fn ($nilai) => $nilai !== null && $nilai !== '');
  $url = fn (array $ubah) => '/topik?'.http_build_query(array_filter(array_merge($param, $ubah), fn ($nilai) => $nilai !== null && $nilai !== ''));
  $namaLevel = ['kritis' => 'Kritis', 'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'];
  $namaWilayah = $f['wilayahId'] ? ($opsiWilayah->firstWhere('id', $f['wilayahId'])?->nama ?? '#'.$f['wilayahId']) : null;
  $jumlahFilter = ($f['wilayahId'] ? 1 : 0) + ($f['dari'] || $f['sampai'] || ($rentang !== '24j' && $f['q'] === '') ? 1 : 0);
  $chip = [];
  if ($f['q'] !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$f['q'].'”', 'hapus' => $url(['q' => null])]; }
  if ($f['level']) { $chip[] = ['label' => 'Level', 'nilai' => implode(', ', array_map(fn ($l) => $namaLevel[$l], $f['level'])), 'hapus' => $url(['level' => null])]; }
  if ($namaWilayah) { $chip[] = ['label' => 'Wilayah', 'nilai' => $namaWilayah, 'hapus' => $url(['wilayah' => null])]; }
  if ($f['dari'] || $f['sampai']) { $chip[] = ['label' => 'Tanggal', 'nilai' => $keteranganWaktu, 'hapus' => $url(['dari' => null, 'sampai' => null])]; }
  elseif ($rentang !== '24j' && $f['q'] === '') { $chip[] = ['label' => 'Rentang', 'nilai' => Rentang::label($rentang), 'hapus' => $url(['rentang' => '24j'])]; }
  if ($f['platform']) { $chip[] = ['label' => 'Platform', 'nilai' => \App\Enums\Platform::label($f['platform']), 'hapus' => $url(['platform' => null])]; }
  if ($urut !== 'terbaru') { $chip[] = ['label' => 'Urutan', 'nilai' => FeedTopik::URUTAN[$urut], 'hapus' => $url(['urut' => null])]; }
  if ($f['jenis']) { $chip[] = ['label' => 'Jenis', 'nilai' => ucfirst($f['jenis']), 'hapus' => $url(['jenis' => null, 'kategori' => null])]; }
  if ($f['kategori']) { $chip[] = ['label' => 'Kategori', 'nilai' => FeedTopik::labelKategori($f['kategori']), 'hapus' => $url(['kategori' => null])]; }
  $tampil = $kartu->count();
  // Tombol Perluas di tampilan kosong (16 Des 2026): Hari ini -> 7 hari -> Bulan ini -> Semua waktu; Bulan lalu -> Semua waktu.
  // Awal bulan (Bulan ini lebih sempit dari 7 hari) langsung ke Semua waktu. Kode lama 30h/90h sudah tidak dipakai.
  $rentangLebar = $f['dari'] || $f['sampai'] ? null : ['24j' => '7h', '7h' => 'bulan', 'bulan' => 'semua', 'bulan_lalu' => 'semua'][$rentang] ?? null;
  if ($rentangLebar === 'bulan' && Rentang::mulai('bulan')->gt(Rentang::mulai('7h'))) { $rentangLebar = 'semua'; }
  // Saran langsung di tampilan kosong: kelompok platform lain yang punya postingan pada saringan yang sama (angka sama dengan pil).
  $saranPlatform = [];
  if ($f['platform']) {
    foreach (['medsos', 'lain'] as $kodeSaran) {
      $nSaran = collect(\App\Enums\Platform::kelompok($kodeSaran))->sum(fn ($p) => (int) ($perPlatform[$p] ?? 0));
      if ($kodeSaran !== $f['platform'] && $nSaran > 0) { $saranPlatform[] = ['label' => \App\Enums\Platform::label($kodeSaran), 'n' => $nSaran, 'url' => $url(['platform' => $kodeSaran])]; }
    }
  }
  // Logo resmi platform (public/assets/img/platforms); grup Facebook memakai logo Facebook, media online ikon koran.
  $logo = fn (string $platform) => '/assets/img/platforms/'.(['facebook_group' => 'facebook', 'media_online' => 'newspaper'][$platform] ?? $platform).'.svg';
  $kapan = fn ($waktu) => \App\Support\Zona::waktu($waktu, 'j F Y \p\u\k\u\l H.i');
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $totalAntrean = array_sum(array_column($antrean, 'jumlah'));
  $maksTeramai = max(1, (int) $teramai->max('n'));
  $maksWilayah = max(1, (int) $wilayahAtensi['baris']->max('jumlah'));
@endphp

<a href="#konten" class="lewati-konten">Lewati ke konten utama</a>
<div class="dashboard-shell ov-shell">
<div class="dashboard-sidebar">
@include('partials.sidebar')
</div>

<main class="dashboard-main ov-main fd fd-hal-topik" id="konten" tabindex="-1">

@include('partials.kepala-c', ['judul' => 'Topik yang ramai'])

@include('partials.tab-halaman')
@include('partials.flash')

@include('partials.bilah-alat', [
  'aksi' => '/topik', 'q' => $f['q'], 'placeholder' => 'Cari topik, tiket, akun, atau wilayah…', 'jumlahFilter' => $jumlahFilter,
  'urut' => $urut, 'opsiUrut' => FeedTopik::URUTAN, 'tersembunyi' => ['platform' => $f['platform'], 'kategori' => $f['kategori'], 'level' => \App\Support\Pilihan::teks($f['level'])],
  'filterView' => 'dasbor._filter', 'aturUlang' => $url(['wilayah' => null, 'rentang' => '24j', 'dari' => null, 'sampai' => null]), 'pilView' => 'dasbor._pil',
])
@include('partials.baris-hasil', ['jumlah' => $total, 'satuan' => 'topik', 'keterangan' => 'dari '.$angka($postinganHasil).' postingan · '.$keteranganWaktu.($terpotong ? ' · dari '.$angka(FeedTopik::MAKS_ISU).' sentimen terbaru' : ''), 'chip' => array_values(array_filter($chip, fn ($c) => ! in_array($c['label'], ['Level', 'Platform'], true))), 'hapusSemua' => '/topik'])
@if ($bolehIsu)
<div class="fd-unduh">
  <a class="fd-btn-outline" href="/topik/ekspor.xlsx{{ $param ? '?'.http_build_query($param) : '' }}">Unduh Excel</a>
  <a class="fd-btn-outline" href="/isu">Lihat per postingan</a>
  <span class="fd-muted">Excel memuat semua postingan dari topik yang tampil.</span>
</div>
@endif

@if ($saranCari->isNotEmpty())
<nav class="fd-saran" aria-label="Kata serupa">Kata serupa:
  @foreach ($saranCari as $kataSaran => $jumlahSaran)<a href="{{ $url(['q' => $kataSaran]) }}">{{ $kataSaran }} <span class="fd-n">{{ $angka($jumlahSaran) }}</span></a>@endforeach
</nav>
@endif

@if ($tiketCocok->isNotEmpty())
<section class="fd-card fd-tiket-cocok" aria-label="Tiket yang cocok">
  <h2 class="fd-rt">Tiket yang cocok</h2>
  <p class="fd-muted kt-catatan">Tiket yang nomornya cocok dengan pencarian Anda.</p>
  @foreach ($tiketCocok as $t)<a class="fd-tl" href="/tiket/{{ $t->id }}"><b class="fd-n">{{ $t->nomor }}</b> {{ \Illuminate\Support\Str::limit($t->ringkasan, 90) }}</a>@endforeach
</section>
@endif

<div class="fd-grid">
<section aria-label="Topik" class="fd-feed" data-feed>
@forelse ($kartu as $k)
  @php
    $kunci = $k['level']->value;
    $sumberKartu = $k['sumber'];
    $punyaTiket = $k['tiket']->isNotEmpty();
    $semuaTiket = $punyaTiket && $k['tanpaTiket'] === 0;
    $tiket1 = $k['tiket']->first();
    $isuMenunggu = $k['isu']->first(fn ($i) => $i->status_verifikasi === \App\Enums\StatusVerifikasi::Menunggu);
    $polda = $k['remah']->first(fn ($s) => $s->jenis === 'polda');
    $tujuan = $polda?->nama ?? $k['remah']->last()?->nama;
    $jenisPlatform = $sumberKartu->pluck('platform')->unique()->values();
    // Satu tombol utama per topik; aksi per alert (PDF, lihat alert, ambil data) ada di menu Lainnya.
    $isuPerSumber = [];
    foreach ($k['isu'] as $isuK) { foreach ($isuK->sumber as $sm) { $isuPerSumber[$sm->id] ??= $isuK; } }
    $aksiDi = [];
    foreach ($sumberKartu as $sm) { if (($isuK = $isuPerSumber[$sm->id] ?? null) && ! in_array($isuK->id, $aksiDi, true)) { $aksiDi[$sm->id] = $isuK->id; } }
    $isuTanpaSumber = $k['isu']->reject(fn ($i) => in_array($i->id, $aksiDi, true));
  @endphp
  <article class="fd-card fd-topik lvl-{{ $kunci }}" aria-labelledby="topik-{{ $k['kunci'] }}">
    <div class="fd-bar" aria-hidden="true"></div>
    <div class="fd-topik-isi">
      <nav class="fd-crumb" aria-label="Lokasi topik">
        <a href="{{ $url(['kategori' => $k['kategori']]) }}">{{ FeedTopik::labelKategori($k['kategori']) }}</a>
        @foreach ($k['remah'] as $sat)<span aria-hidden="true">›</span><a href="{{ $url(['wilayah' => $sat->id]) }}">{{ $sat->nama }}</a>@endforeach
      </nav>
      <div class="fd-judul-row">
        <h2 id="topik-{{ $k['kunci'] }}">{{ $k['judul'] }}</h2>
        @if ($semuaTiket)<span class="fd-lvl lvl-tiket">JADI TIKET</span>@else<span class="fd-lvl">{{ mb_strtoupper($k['level']->label()) }}</span>@endif
      </div>
      @if ($k['inti'] && $k['inti'] !== $k['judul'])<p class="fd-inti"><span class="fd-inti-label">Inti</span> {{ $k['inti'] }}</p>@endif
      <div class="fd-meta">
        <b class="fd-count">{{ $k['jumlah'] > 1 ? $k['jumlah'].' berita serupa' : '1 berita' }}</b>
        @if ($k['impresi'] > 0)<b class="fd-tayangan fd-n">{{ $angka($k['impresi']) }}+ tayangan</b>@endif
        <span class="fd-n fd-muted">{{ $angka($k['engagement']) }} interaksi · terakhir {{ $kapan($k['terakhir_at']) }}</span>
        @include('partials.chip-alasan', ['alasan' => $k['alasan']])
        {{-- Postingan ambil cepat yang terlipat tetap terlihat asalnya; yang tampil sudah berlabel sendiri. --}}
        @if ($sumberKartu->slice(3)->contains('asal', 'cepat') && ! $sumberKartu->take(3)->contains('asal', 'cepat'))<span class="badge badge-cepat">Ambil cepat</span>@endif
      </div>

      <div class="fd-sumber" aria-label="Sumber dalam topik ini">
        @foreach ($sumberKartu->take(3) as $s)@include('partials.feed-sumber', ['s' => $s, 'isuS' => $isuPerSumber[$s->id] ?? null, 'levelTopik' => $k['level']])@endforeach
        @if ($sumberKartu->count() > 3)
          <details class="fd-lagi"><summary>Tampilkan {{ $sumberKartu->count() - 3 }} sumber lagi</summary>
            @foreach ($sumberKartu->slice(3) as $s)@include('partials.feed-sumber', ['s' => $s, 'isuS' => $isuPerSumber[$s->id] ?? null, 'levelTopik' => $k['level']])@endforeach
          </details>
        @endif
      </div>

      @if ($isuTanpaSumber->isNotEmpty())
      <details class="fd-lagi fd-data">
        <summary>Sumber data lain ({{ $isuTanpaSumber->count() }})</summary>
        <ul class="fd-data-daftar">
          @foreach ($isuTanpaSumber as $i)
            <li>
              <span class="badge {{ $i->level->kelasBadge() }}">{{ $i->level->label() }}</span>
              <span class="fd-data-judul">{{ \Illuminate\Support\Str::limit($i->judul(), 90) }}</span>
            </li>
          @endforeach
        </ul>
      </details>
      @endif

      <div class="fd-aksi">
        <span class="fd-aksi-teks">Saran tujuan: <b>{{ $tujuan ?? 'pilih saat membuat tiket' }}</b> ·
          {{-- Respon milik satuan di luar cakupan akun ini: cukup tahu sudah ada, nomor dan statusnya tidak ditampilkan. --}}
          @if ($semuaTiket && ! $k['tiketDapatDilihat']) sudah ada tiket di satuan lain
          @elseif ($semuaTiket) tiket <b class="fd-n">{{ $tiket1->nomor }}</b> ({{ $tiket1->status->label() }})
          @elseif ($punyaTiket) {{ $k['tiket']->count() }} tiket sudah ada{{ $k['tiketDapatDilihat'] ? ' ('.$tiket1->nomor.')' : '' }}, {{ $k['tanpaTiket'] }} sentimen belum
          @else belum ada tiket @endif</span>
        <span class="fd-aksi-tombol">
        @if ($bolehIsu || $bolehAlarm)
          <details class="fd-abaikan"><summary class="fd-btn fd-btn-outline">Lainnya</summary>
            <div class="fd-abaikan-form fd-lainnya">
              @foreach ($k['isu'] as $i)
                @if ($k['isu']->count() > 1)<span class="fd-muted">{{ \Illuminate\Support\Str::limit($i->judul(), 60) }}</span>@endif
                @include('dasbor._aksi-isu')
              @endforeach
            </div>
          </details>
        @endif
        @if ($semuaTiket)
          @if ($k['tiketDapatDilihat'])<a class="fd-btn fd-btn-primary" href="/tiket/{{ $tiket1->id }}">Lihat tiket →</a>@endif
        @else
          @if ($bolehVerifikasi && $isuMenunggu)
            <details class="fd-abaikan"><summary class="fd-btn fd-btn-outline">Abaikan</summary>
              <form method="post" action="/isu/{{ $isuMenunggu->id }}/tidak-relevan" class="fd-abaikan-form">@csrf
                <b class="fd-abaikan-judul">Abaikan topik ini?</b>
                <p class="fd-abaikan-ket">Topik hilang dari daftar ini dan tidak dibuatkan tiket. Masih bisa dilihat di @if ($bolehAlarm)<a href="/alarm?verifikasi=tidak_relevan">Sentimen diabaikan</a>@else Antrean sentimen, status Tidak relevan @endif.</p>
                <label for="alasan-{{ $k['kunci'] }}">Alasan (wajib)</label>
                <input id="alasan-{{ $k['kunci'] }}" name="alasan" required maxlength="2000" placeholder="Contoh: berita lama, bukan wilayah Polri">
                <button type="submit" class="fd-btn fd-btn-primary">Abaikan</button>
              </form>
            </details>
            @if ($isuMenunggu->negatif())<form method="post" action="/isu/{{ $isuMenunggu->id }}/early-warning" onsubmit="return confirm('Kirim sentimen ini sebagai peringatan dini ke Mabes?')">@csrf<button type="submit" class="fd-btn fd-btn-outline">Peringatan dini</button></form>@endif
          @endif
          @if ($punyaTiket)
            @if ($k['gabung'])
              <form method="post" action="{{ route('topik.gabung-tiket', $k['kejadian_id']) }}">@csrf<button type="submit" class="fd-btn fd-btn-primary">Gabung ke tiket {{ $tiket1->nomor }}</button></form>
            @elseif ($k['digabung'])<span class="fd-muted">Sudah digabung ke <a href="/tiket/{{ $tiket1->id }}">{{ $tiket1->nomor }}</a></span>
            @elseif ($k['tiketDapatDilihat'])<a class="fd-btn fd-btn-outline" href="/tiket/{{ $tiket1->id }}">Lihat tiket {{ $tiket1->nomor }}</a>@endif
          @elseif ($bolehBuat && $k['utama'] && $k['utama']->negatif())
            <a class="fd-btn fd-btn-primary" href="/alarm?id={{ $k['utama']->id }}#ews-next-action">Buat tiket</a>
          @endif
          @if (! $bolehVerifikasi && ! $bolehBuat && ! $punyaTiket)<span class="fd-muted">Verifikasi oleh Operator Pemantau, tiket oleh Mabes</span>@endif
        @endif
        </span>
      </div>
    </div>
  </article>
@empty
  <div class="fd-card fd-kosong" role="status">
    @if ($f['q'] !== '')
      <h2>Tidak ada hasil untuk “{{ $f['q'] }}”</h2>
      <p>Tidak ada topik, postingan, akun, wilayah, atau nomor tiket yang cocok dalam {{ $keteranganWaktu }}.</p>
      <a class="fd-btn fd-btn-primary" href="{{ $url(['q' => null]) }}">Hapus pencarian</a>
    @elseif ($chip)
      <h2>Tidak ada topik yang cocok dengan filter</h2>
      <p>Coba kurangi filter atau perluas rentang waktu.</p>
      <div class="fd-kosong-aksi">
        @if ($rentangLebar)<a class="fd-btn fd-btn-primary" href="{{ $url(['rentang' => $rentangLebar]) }}">Perluas ke {{ Rentang::label($rentangLebar) }}</a>@endif
        @foreach ($saranPlatform as $saran)<a class="fd-btn-outline" href="{{ $saran['url'] }}">Tampilkan {{ $saran['label'] }} ({{ $angka($saran['n']) }})</a>@endforeach
        <a class="fd-btn-outline" href="/topik">Atur ulang filter</a>
      </div>
    @else
      <h2>Belum ada topik {{ $keteranganWaktu === 'hari ini' ? 'hari ini' : 'dalam '.$keteranganWaktu }}</h2>
      <p>Belum ada postingan terkait sentimen di wilayah Anda pada rentang waktu ini. Bisa juga pengambilan data belum menemukan postingan baru. Topik muncul setelah postingan masuk dan dikelompokkan.</p>
      @if ($rentangLebar)<a class="fd-btn fd-btn-primary" href="{{ $url(['rentang' => $rentangLebar]) }}">Perluas ke {{ Rentang::label($rentangLebar) }}</a>@endif
    @endif
  </div>
@endforelse

@if ($tampil > 0)
  <div class="fd-foot">
    <span>Menampilkan {{ $tampil }} dari {{ $angka($total) }} topik · urut {{ mb_strtolower(FeedTopik::URUTAN[$urut]) }}</span>
    @if ($total > $tampil && $batas < 100)<a class="fd-link" href="{{ $url(['batas' => min(100, $batas + 10)]) }}" data-muat-lagi>Muat lebih banyak</a>
    @elseif ($total > $tampil)<span role="note">Paling banyak 100 topik ditampilkan. Pakai filter atau cari supaya daftar lebih sedikit.</span>@endif
  </div>
@endif
</section>

<aside class="fd-rail" aria-label="Ringkasan samping">
  <section class="fd-card fd-rail-card" aria-labelledby="rail-antrean">
    <h2 id="rail-antrean" class="fd-rt fd-rt-antre">Antrean Anda @if ($totalAntrean > 0)<span class="fd-antre-total" aria-label="{{ $angka($totalAntrean) }} menunggu tindakan">{{ $angka($totalAntrean) }}</span>@endif</h2>
    @if ($antrean === [] || $totalAntrean === 0)
      <p class="fd-antre-kosong">Semua beres. Tidak ada yang menunggu tindakan Anda.</p>
    @else
    <p class="fd-muted kt-catatan">Pekerjaan yang menunggu tindakan Anda. Pilih baris untuk membukanya.</p>
    <ul class="fd-antrean">
      @foreach ($antrean as $a)@if ($a['jumlah'] > 0)<li><a href="{{ $a['url'] }}" class="{{ $a['sla'] ? 'is-sla' : '' }}"><span class="fd-antre-judul">{{ ucfirst($a['judul']) }}</span><b class="fd-antre-n fd-n">{{ $angka($a['jumlah']) }}</b><span class="fd-antre-panah" aria-hidden="true">›</span></a></li>@endif @endforeach
    </ul>
    @endif
    @if ($bolehAlarm && $jumlahDiabaikan > 0)<a class="fd-antre-abaikan" href="/alarm?verifikasi=tidak_relevan">Sentimen diabaikan <b class="fd-n">{{ $angka($jumlahDiabaikan) }}</b></a>@endif
  </section>

  <section class="fd-card fd-rail-card" aria-labelledby="rail-teramai">
    <h2 id="rail-teramai" class="fd-rt">Topik teramai</h2>
    @if ($teramai->isEmpty())
      <p class="fd-muted">Belum ada topik.</p>
    @else
      <p class="fd-muted kt-catatan">Jumlah postingan per topik, sesuai saringan halaman ini.</p>
      @foreach ($teramai->take(5) as $t)@include('partials.baris-topik')@endforeach
      @if ($teramai->count() > 5)
        <details class="kt-sisa">
          <summary>Lihat semua {{ $teramai->count() }}</summary>
          @foreach ($teramai->slice(5) as $t)@include('partials.baris-topik')@endforeach
        </details>
      @endif
    @endif
  </section>

  <section class="fd-card fd-rail-card" aria-labelledby="rail-wilayah">
    <h2 id="rail-wilayah" class="fd-rt">Data teramai · {{ $wilayahAtensi['tingkat'] }}</h2>
    <p class="fd-muted kt-catatan">Jumlah topik per wilayah, sesuai saringan halaman ini.</p>
    @forelse ($wilayahAtensi['baris'] as $baris)
      <div class="fd-bars"><a class="fd-tl" href="{{ $baris['tautan'] }}">{{ $baris['nama'] }}</a><span class="fd-meter is-oranye" aria-hidden="true"><i style="width:{{ round($baris['jumlah'] / $maksWilayah * 100) }}%"></i></span><b class="fd-n">{{ $angka($baris['jumlah']) }}</b></div>
    @empty<p class="fd-muted">Belum ada topik yang wilayahnya diketahui.</p>@endforelse
    @if ($wilayahAtensi['hanya_polda'] > 0)<p class="fd-muted">{{ $angka($wilayahAtensi['hanya_polda']) }} topik hanya diketahui sampai tingkat {{ $wilayahAtensi['polda'] }}.</p>@endif
    @if ($bolehPeta)<a class="fd-link" href="/peta">Buka peta →</a>@endif
  </section>
</aside>
</div>

{{-- Aturan skor dan level juga di sini: peran tanpa menu Alert (mis. peran Polda) membaca level dari Topik. --}}
@include('alarm._petunjuk-skor')
@include('partials.cara-baca')
@include('partials.app-footer')
</main>
</div>
@include('partials.mobile-nav')
<script src="/assets/js/notifikasi-badge.js?v={{ filemtime(public_path('assets/js/notifikasi-badge.js')) }}" defer></script>
<script src="/assets/js/pilih-cari.js?v={{ filemtime(public_path('assets/js/pilih-cari.js')) }}" defer></script>
<script src="/assets/js/lipat-ponsel.js?v={{ filemtime(public_path('assets/js/lipat-ponsel.js')) }}" defer></script>
<script src="/assets/js/muat-lagi.js?v={{ filemtime(public_path('assets/js/muat-lagi.js')) }}" defer></script>
<script src="/assets/js/ganti-isi.js?v={{ filemtime(public_path('assets/js/ganti-isi.js')) }}" defer></script>
@include('partials.rail-menempel')
</body>
</html>
