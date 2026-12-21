@extends('layouts.app')

@section('judul', 'Ringkasan')
@section('gaya-c', '1')

@push('kepala')
<link rel="stylesheet" href="/assets/vendor/leaflet/leaflet.css">
@endpush
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush

@section('aksi-kepala')
@include('partials.periode-pilih', ['aksi' => '/ringkasan'])
@endsection

@section('isi')
@php
  $pengguna = auth()->user();
  $bolehAlarm = $pengguna->punyaHak(\App\Enums\Hak::MenuAlarm);
  $bolehTiket = $pengguna->punyaHak(\App\Enums\Hak::TiketLihat);
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  // Periode terpilih ikut di tautan pilih sentimen dan "Grafik gabungan", supaya memilih sentimen tidak mengembalikan periode ke hari ini.
  $periodeKueri = $rk['periode'] === 'hari' ? '' : http_build_query(['periode' => $rk['periode']] + ($rk['periode'] === 'rentang' ? ['dari' => $rk['dari'], 'sampai' => $rk['sampai']] : []));
  // Ikon garis kecil (viewBox 24) yang dipakai kartu angka, daftar, dan legenda halaman ini.
  $ikonGaris = [
      'frown' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 16.2c1-1.3 2.2-2 3.5-2s2.5.7 3.5 2"/><path d="M9 9.5h.01M15 9.5h.01"/>',
      'neutral' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 15h7M9 9.5h.01M15 9.5h.01"/>',
      'smile' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 14c1 1.3 2.2 2 3.5 2s2.5-.7 3.5-2M9 9.5h.01M15 9.5h.01"/>',
      'ticket' => '<path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z"/>',
      'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
      'timer' => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 1.5M9.5 2.5h5"/>',
      'spinner' => '<path d="M12 3a9 9 0 1 0 9 9"/>',
      'check' => '<path d="M5 12.5l4.5 4.5L19 7"/>',
      'flame' => '<path d="M12 3c1 3.5 5 5.5 5 10a5 5 0 0 1-10 0c0-2.4 1.2-4 2.5-5 .2 1.8 1 3 2.5 3.5C11 9 11 6 12 3z"/>',
      'range' => '<path d="M4 12h16M4 8v8M20 8v8"/>',
      'kilat' => '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/>',
      'pasir' => '<path d="M6 2h12M6 22h12M7 2v3a5 5 0 0 0 10 0V2M7 22v-3a5 5 0 0 1 10 0v3"/>',
      'chevron' => '<path d="M9 6l6 6-6 6"/>',
      'pin' => '<path d="M12 21s7-6.2 7-11.5a7 7 0 1 0-14 0C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
      'naik' => '<path d="M7 17L17 7M9 7h8v8"/>',
      'turun' => '<path d="M7 7l10 10M17 9v8H9"/>',
      'datar' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
      'peringatan' => '<path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17.5v.5"/>',
  ];
  $ik = fn (string $nama, int $u = 14, string $warna = 'currentColor') => '<svg viewBox="0 0 24 24" width="'.$u.'" height="'.$u.'" fill="none" stroke="'.$warna.'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$ikonGaris[$nama].'</svg>';
  $ew = $ringkas['early_warning'];
  // Tautan ke daftar /alarm membawa periode Ringkasan supaya jumlahnya sama dengan yang dilihat.
  $keAlarm = fn (array $q) => '/alarm?'.http_build_query($q + ['dari' => $rk['dari'], 'sampai' => $rk['sampai']]);
  // Sebaran dan kartu Level hanya menghitung data negatif; saringan level di Data Sentimen membatasi ke data negatif yang sama.
  $semuaLevel = ['level' => 'kritis,tinggi,sedang,rendah'];
  // Kartu Tiket menghitung tiket yang dibuat dalam periode ini; daftarnya dibuka dengan periode yang sama.
  $keTiket = fn (array $q = []) => '/tiket?'.http_build_query($q + ['dari' => $rk['dari'], 'sampai' => $rk['sampai']]);
  $an = $ringkas['analitik'];
  $tiket = $ringkas['tiket'];
  $totalAlert = array_sum($ew['per_level']);
  // Baris bar: [nama, jumlah, tautan]; bar dibandingkan dengan nilai terbesar di kelompoknya.
  $bar = function (array $baris) use ($angka) {
      $maks = max(1, 0, ...array_column($baris, 1));
      $html = '';
      foreach ($baris as [$nama, $jumlah, $tautan]) {
          $label = $tautan ? '<a class="fd-tl" href="'.e($tautan).'">'.e($nama).'</a>' : '<span>'.e($nama).'</span>';
          $html .= '<div class="fd-bars rk-bars">'.$label.'<span class="fd-meter" aria-hidden="true"><i style="width:'.round($jumlah / $maks * 100).'%"></i></span><b class="fd-n">'.$angka($jumlah).'</b></div>';
      }

      return $html;
  };
  $barisWilayah = $wilayah['baris']->map(fn ($b) => [$b['nama'], $b['jumlah'], $bolehAlarm ? $keAlarm(['wilayah' => $b['id'], 'verifikasi' => 'semua'] + $semuaLevel) : null])->all();
  if ($wilayah['hanya_polda'] > 0) {
      $barisWilayah[] = [$wilayah['polda'].' (tingkat Polda)', $wilayah['hanya_polda'], null];
  }
  if ($tanpaWilayah > 0) {
      $barisWilayah[] = ['Mabes · semua wilayah', $tanpaWilayah, $bolehAlarm ? $keAlarm(['tanpa_wilayah' => 1, 'verifikasi' => 'semua'] + $semuaLevel) : null];
  }
  // Alert di satuan yang bukan bawahan Polda mana pun, supaya jumlah baris sama dengan total.
  if (($lain = $totalAlert - array_sum(array_column($barisWilayah, 1))) > 0) {
      $barisWilayah[] = ['Satuan lain', $lain, null];
  }
  // Baris tambahan (tingkat Polda, Mabes, Satuan lain) ikut urutan terbanyak, bukan menempel di bawah.
  usort($barisWilayah, fn ($a, $b) => $b[1] <=> $a[1]);
@endphp
@include('partials.gaya-rk')

@if (! $adaData)
  <div class="fd-card fd-kosong" role="status"><h2>Wilayah Anda belum punya sentimen atau tiket</h2><p>Angka muncul setelah pemantauan menemukan postingan yang cocok dengan kata kunci.</p></div>
@else
@php
  $barisTerpilih = collect($saw)->first(fn ($b) => $b['isu']->id === $terpilih?->id);
  $des = fn ($n, $d = 2) => number_format((float) $n, $d, ',', '.');
  $teksPrakiraan = fn (?array $pr) => match (true) {
      $pr === null => 'skor baru mulai dicatat',
      $pr['ke'] !== null => 'naik ke '.$pr['ke']->label().' sekitar '.$pr['jam'].' jam lagi',
      $pr['per_jam'] > 0 => 'skor naik '.$des($pr['per_jam'], 1).' per jam',
      $pr['per_jam'] < 0 => 'skor turun '.$des(abs($pr['per_jam']), 1).' per jam',
      default => 'tertahan',
  };
  $wilayahIsu = fn ($isu) => $isu->satuanWilayah?->nama ?? 'Mabes · semua wilayah';
  $nomorAlert = fn ($isu) => 'AL-'.str_pad((string) $isu->id, 6, '0', STR_PAD_LEFT);
  $putusan = $grafik['putusan'] ?? null;
  // Prakiraan: gabungan = perubahan jumlah alert Tinggi/Kritis 24 jam; satu alert = laju skornya per jam.
  $pr = $grafik['prakiraan'] ?? null;
  $skorKini = (float) ($grafik ? ($grafik['titik']->last()->skor ?? 0) : 0);
  $ubah = match (true) {
      $pr === null => null,
      $terpilih !== null => (float) $pr['per_jam'],
      default => $grafik['depan'] - $skorKini,
  };
  // Kartu ini menulis satuan lengkap ("2 jam 5 menit"); Zona::durasi tetap ringkas untuk halaman lain.
  $lama = function ($detik) {
      if ($detik < 60) {
          return '< 1 menit';
      }
      $m = (int) round($detik / 60);
      // Lewat sehari: hari + jam seperti Zona::durasi, menit tidak lagi berarti di skala itu.
      if ($m >= 1440) {
          return trim(intdiv($m, 1440).' hari'.(intdiv($m % 1440, 60) ? ' '.intdiv($m % 1440, 60).' jam' : ''));
      }

      return trim(($m >= 60 ? intdiv($m, 60).' jam ' : '').($m % 60 ? ($m % 60).' menit' : ''));
  };
  $akanNaik = count(array_filter($saw, fn ($b) => ($b['prakiraan']['ke'] ?? null) !== null));
  $naikTanpaTiket = count(array_filter($saw, fn ($b) => ($b['prakiraan']['ke'] ?? null) !== null && ! $b['isu']->tiket_exists));
  $labelNilai = ['berhasil' => 'Berhasil', 'gagal' => 'Gagal', 'dimaklumi' => 'Dimaklumi', 'netral' => 'Tidak dihitung', 'berjalan' => 'Berjalan'];
  $warnaNilai = ['berhasil' => '#16A34A', 'gagal' => '#DC2626', 'berjalan' => '#2563EB', 'dimaklumi' => '#94A3B8', 'netral' => '#CBD5E1'];
  $dinilai = array_sum($hasil);
@endphp

<div class="rk-layar rk-ringkasan">
  {{-- Strip angka: empat kartu setara (urutan: Topik teramai, Statistik sentimen, Tiket, Waktu respons). Tiap kartu beranatomi sama: ikon + judul (+ pil status di kanan), angka besar + gambar mini,
       satu baris legenda. Judul yang punya rincian atau tujuan berupa tombol/tautan itu sendiri. --}}
  <div class="fd-card rk-kpi">
    @php
      // Jumlah postingan per hari di seluruh topik teramai (kunci hari sama dengan grafik tren topik): bahan garis mini dan pil kemarin-hari ini.
      $perHariTop = [];
      foreach ($topTopik as $tp) { foreach (array_values($tp['hari']) as $j => $v) { $perHariTop[$j] = ($perHariTop[$j] ?? 0) + (int) $v; } }
      ksort($perHariTop);
      $nTop = count($perHariTop);
      $maksTop = max(1, ...($perHariTop ?: [1]));
      $titikTop = [];
      foreach ($perHariTop as $j => $v) { $titikTop[] = [$nTop > 1 ? round(100 * $j / ($nTop - 1), 2) : 50, round(27 - 24 * $v / $maksTop, 2)]; }
      $garisTop = $titikTop ? 'M'.implode(' L', array_map(fn ($t) => $t[0].' '.$t[1], $titikTop)) : '';
      $ubahTop = $ubahTopik; $bandingTeks = $rk['banding']['teks'] ?? null;
      // Dasar kecil membuat persen meledak (9 → 597 = 6533%): mulai dua kali lipat, pil menulis kelipatan (66×).
      $kaliTop = $ubahTop !== null && $ubahTop >= 100 ? $postinganTopik / $laluTopik : null;
      $pilTop = $ubahTop === null ? null : ($kaliTop !== null ? ($kaliTop < 10 ? str_replace('.', ',', (string) round($kaliTop, 1)) : $angka((int) round($kaliTop))).'×' : abs($ubahTop).'%');
    @endphp
    <section class="rk-kpi-butir" aria-labelledby="rk-top">
      <div class="rk-kepala"><span class="rk-ikon is-jingga" aria-hidden="true">{!! $ik('activity', 18) !!}</span><h2 id="rk-top">@if ($topTopik !== [])<button type="button" class="rk-teks rk-judul-aksi" data-rk-rinci="rk-top-rinci" aria-label="{{ count($topTopik) }} topik teramai" title="Buka rincian {{ count($topTopik) }} topik teramai"><span class="rk-judul-teks">Topik teramai</span> {!! $ik('chevron', 14) !!}</button>@else Topik teramai @endif</h2>@if ($ubahTop !== null)<span class="rk-cip rk-cip-kanan {{ $ubahTop > 0 ? 'is-jingga' : ($ubahTop < 0 ? 'is-hijau' : 'is-netral') }}" tabindex="0" data-tip="{{ ucfirst($rk['label']) }} {{ $bandingTeks }} · postingan seluruh topik teramai {{ $angka($laluTopik) }} → {{ $angka($postinganTopik) }} ({{ $ubahTop > 0 ? '+' : '' }}{{ $ubahTop }}%)">{{ $ubahTop > 0 ? '↑' : ($ubahTop < 0 ? '↓' : '→') }} {{ $pilTop }}</span>@endif</div>
      <div class="rk-nilai"><b>{{ $angka($postinganTopik) }} <small>postingan</small></b>@if ($garisTop !== '')<svg class="rk-vis rk-spark" viewBox="0 0 100 30" preserveAspectRatio="none" role="img" aria-label="Postingan per hari, 7 hari terakhir"><defs><linearGradient id="rk-spark-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#EA580C" stop-opacity=".26"/><stop offset="1" stop-color="#EA580C" stop-opacity="0"/></linearGradient></defs><path d="{{ $garisTop }} L100 30 L0 30 Z" fill="url(#rk-spark-g)"/><path d="{{ $garisTop }}" fill="none" stroke="#EA580C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/></svg>@endif</div>
      @if ($topTopik === [])<p class="rk-kecil rk-lg">Belum ada postingan bertopik.</p>
      @elseif ($laluTopik === 0 && $bandingTeks)<p class="rk-kecil rk-lg rk-lg-satu" title="Belum ada data pembanding: periode {{ str_replace('vs ', '', $bandingTeks) }} belum punya postingan bertopik, jadi kenaikan tidak dihitung."><span><em>Belum ada data pembanding</em></span></p>
      @elseif ($laluTopik !== null && $bandingTeks)@php $selisihTop = $postinganTopik - $laluTopik; @endphp<p class="rk-kecil rk-lg rk-lg-satu" title="{{ $angka($laluTopik) }} postingan {{ $bandingTeks === 'vs kemarin' ? 'kemarin' : str_replace('vs ', '', $bandingTeks) }}, {{ $angka($postinganTopik) }} postingan {{ $rk['label'] }}"><span>{!! $ik($selisihTop > 0 ? 'naik' : ($selisihTop < 0 ? 'turun' : 'datar'), 15, $selisihTop > 0 ? '#EA580C' : ($selisihTop < 0 ? '#1B8A53' : '#64748B')) !!}<em>@if ($selisihTop > 0)Naik {{ $angka($selisihTop) }} postingan @elseif ($selisihTop < 0)Turun {{ $angka(-$selisihTop) }} postingan @else Tidak berubah @endif</em></span></p>
      @else<p class="rk-kecil rk-lg rk-lg-satu" title="Teramai: {{ $topTopik[0]['label'] }} · {{ $angka($topTopik[0]['total']) }} postingan {{ $rk['periode'] === 'hari' ? 'hari ini' : $rk['label'] }}"><span>{!! $ik('flame', 15, '#EA580C') !!}<em>Teramai: {{ $topTopik[0]['label'] }} · {{ $angka($topTopik[0]['total']) }}</em></span></p>@endif
      <p class="rk-kecil rk-kpi-ket">{{ ucfirst($rk['label']) }}@if ($ubahTop !== null && $bandingTeks) · {{ $bandingTeks }}@endif</p>
    </section>

    {{-- Sentimen postingan pada periode terpilih (bawaan hari ini): persen negatif besar, bar tiga warna di sebelahnya, legenda satu baris. Periode lain di Rincian. --}}
    @php
      $sj = $sentimen['jumlah'];
      $sd = array_sum($sj);
      $sp = fn ($n) => $sd > 0 ? (int) round($n / $sd * 100) : 0;
      $poinNeg = null;
      if ($sd > 0 && $laluNegatif && $laluNegatif['total'] > 0 && $bandingTeks) {
        $poinNeg = $sp($sj['negatif']) - (int) round($laluNegatif['negatif'] / $laluNegatif['total'] * 100);
      }
      // Pembanding kosong (QC 15 Des 2026): disebut di keterangan bawah, pendek supaya tetap satu baris.
      $tanpaBanding = $poinNeg === null && $sd > 0 && $bandingTeks && $laluNegatif && $laluNegatif['total'] === 0;
    @endphp
    <section class="rk-kpi-butir" aria-labelledby="rk-stat-sentimen">
      <div class="rk-kepala"><span class="rk-ikon is-merah" aria-hidden="true">{!! $ik('frown', 18) !!}</span><h2 id="rk-stat-sentimen"><button type="button" class="rk-teks rk-judul-aksi" data-rk-rinci="rk-sentimen-rinci" title="Buka rincian statistik sentimen"><span class="rk-judul-teks">Sentimen</span> {!! $ik('chevron', 14) !!}</button></h2>@if ($poinNeg !== null)<span class="rk-cip rk-cip-kanan {{ $poinNeg > 0 ? 'is-merah' : ($poinNeg < 0 ? 'is-hijau' : 'is-netral') }}" tabindex="0" data-tip="{{ ucfirst($rk['label']) }} {{ $bandingTeks }} · bagian negatif {{ $sp($sj['negatif']) - $poinNeg }}% → {{ $sp($sj['negatif']) }}%{{ $poinNeg > 0 ? ', naik '.$poinNeg.'%' : ($poinNeg < 0 ? ', turun '.abs($poinNeg).'%' : ', tidak berubah') }}">{{ $poinNeg > 0 ? '↑' : ($poinNeg < 0 ? '↓' : '→') }} {{ abs($poinNeg) }}%</span>@endif</div>
      @if ($sd === 0)
        <p class="rk-nilai rk-kosong"><b>Belum ada postingan</b></p>
        <p class="rk-kecil">Persentase muncul setelah postingan dinilai sentimennya.</p>
        <p class="rk-kecil rk-kpi-ket">{{ ucfirst($sentimen['label']) }}</p>
      @else
        <div class="rk-nilai"><b>{{ $sp($sj['negatif']) }}% <small>negatif</small></b><span class="rk-vis rk-sen-bar" role="img" aria-label="{{ $sp($sj['positif']) }}% positif, {{ $sp($sj['netral']) }}% netral, {{ $sp($sj['negatif']) }}% negatif"><i class="is-merah" style="width:{{ $sj['negatif'] / $sd * 100 }}%"></i><i class="is-abu" style="width:{{ $sj['netral'] / $sd * 100 }}%"></i><i class="is-hijau" style="width:{{ $sj['positif'] / $sd * 100 }}%"></i></span></div>
        <p class="rk-kecil rk-lg rk-lg-sen"><span>{!! $ik('neutral', 15, '#64748B') !!}{{ $sp($sj['netral']) }}% netral</span><span>{!! $ik('smile', 15, '#1B8A53') !!}{{ $sp($sj['positif']) }}% positif</span></p>
        <p class="rk-kecil rk-kpi-ket" @if ($tanpaBanding) title="Belum ada data pembanding: periode {{ str_replace('vs ', '', $bandingTeks) }} belum punya postingan yang dinilai." @endif>{{ ucfirst($sentimen['label']) }}@if ($poinNeg !== null) · {{ $bandingTeks }}@elseif ($tanpaBanding) · {{ 'tanpa pembanding' }}@endif</p>
      @endif
    </section>

    @if ($bolehTiket)
    {{-- Angka sama dengan chip di /tiket: semua respon dalam cakupan, tidak mengikuti periode. --}}
    @php
      $ps = $tiket['per_status'];
      $tkTerlambat = (int) $tiket['melewati_sla'];
      $tkKirim = (int) (($ps['baru'] ?? 0) + ($ps['terkirim'] ?? 0));
      $tkProses = (int) (($ps['dalam_penanganan'] ?? 0) + ($ps['konfirmasi_lapangan'] ?? 0) + ($ps['dikembalikan'] ?? 0));
      $tkValid = (int) ($ps['menunggu_validasi'] ?? 0);
      $tkSelesai = (int) ($ps['tertangani'] ?? 0);
      $tkJumlah = max(1, (int) $tiket['total']);
      $tkBagian = [[$tkKirim, '#3B82F6'], [$tkProses, '#EAB308'], [$tkValid, '#8B5CF6'], [$tkSelesai, '#16A34A']];
    @endphp
    <section class="rk-kpi-butir" aria-labelledby="rk-tiket">
      <div class="rk-kepala"><span class="rk-ikon is-biru" aria-hidden="true">{!! $ik('ticket', 18) !!}</span><h2 id="rk-tiket"><a class="rk-teks rk-judul-aksi" href="{{ $keTiket() }}" title="Buka tiket"><span class="rk-judul-teks">Tiket</span> {!! $ik('chevron', 14) !!}</a></h2><a class="rk-cip rk-cip-kanan{{ $tkTerlambat > 0 ? ' is-merah' : ' is-netral' }}" href="{{ $keTiket(['status' => 'lewat_sla']) }}" data-tip="{{ $angka($tkTerlambat) }} tiket melewati batas waktu penanganan. Klik untuk membuka daftarnya.">{{ $angka($tkTerlambat) }} terlambat</a></div>
      <div class="rk-nilai"><b>{{ $angka($tiket['total']) }}</b><span class="rk-vis rk-tumpuk-tiket" role="img" aria-label="{{ $angka($tkKirim) }} terkirim, {{ $angka($tkProses) }} dalam penanganan, {{ $angka($tkValid) }} menunggu validasi, {{ $angka($tkSelesai) }} tertangani">@if ($tiket['total'] > 0)@foreach ($tkBagian as [$n, $warna])@if ($n > 0)<i style="width:{{ $n / $tkJumlah * 100 }}%;background:{{ $warna }}"></i>@endif @endforeach @endif</span></div>
      <p class="rk-kecil rk-lg rk-lg-tiket">@foreach ([[0, 'baru', $tkKirim, 'terkirim', 'terkirim'], [1, 'ditangani', $tkProses, 'dalam penanganan', 'diproses'], [2, 'menunggu_validasi', $tkValid, 'menunggu validasi', 'validasi'], [3, 'tertangani', $tkSelesai, 'tertangani', 'tertangani']] as [$k, $href, $n, $nama, $pendek])<span><i class="rk-titik" style="background:{{ $tkBagian[$k][1] }}" aria-hidden="true"></i><a href="{{ $keTiket(['status' => $href]) }}" title="{{ $angka($n) }} {{ $nama }}"><span class="rk-lg-panjang">{{ $angka($n) }} {{ $nama }}</span><span class="rk-lg-pendek">{{ $angka($n) }} {{ $pendek }}</span></a></span>@endforeach</p>
      <p class="rk-kecil rk-kpi-ket">{{ ucfirst($rk['label']) }}</p>
    </section>
    @endif

    @if ($bolehTiket)
    {{-- Waktu respons: dari respon ditugaskan sampai ditutup, sama dengan hitungan poin respons. --}}
    <section class="rk-kpi-butir" aria-labelledby="rk-respons" title="Dihitung dari tiket ditugaskan sampai diajukan, tanpa masa menunggu validasi">
      <div class="rk-kepala"><span class="rk-ikon is-hijau" aria-hidden="true">{!! $ik('timer', 18) !!}</span><h2 id="rk-respons"><button type="button" class="rk-teks rk-judul-aksi" data-rk-rinci="rk-respons-rinci" aria-label="Rincian waktu respons" title="Buka rincian waktu respons"><span class="rk-judul-teks">Waktu respons</span> {!! $ik('chevron', 14) !!}</button></h2>@if ($respons['jumlah'] > 0)<span class="rk-cip rk-cip-kanan is-netral" tabindex="0" title="" data-tip="Rata-rata dari {{ $angka($respons['jumlah']) }} tiket yang selesai ditangani, dihitung dari tiket ditugaskan sampai diajukan, tanpa masa menunggu validasi">{{ $angka($respons['jumlah']) }} tiket</span>@endif</div>
      @if ($respons['jumlah'] === 0)
        <p class="rk-nilai rk-kosong"><b>Belum ada tiket</b></p>
        <p class="rk-kecil">Rata-rata waktu muncul setelah tiket pertama selesai ditangani.</p>
        <p class="rk-kecil rk-kpi-ket">{{ ucfirst($rk['label']) }}</p>
      @else
        @php $posisiRata = $respons['lama'] > $respons['cepat'] ? ($respons['rata'] - $respons['cepat']) / ($respons['lama'] - $respons['cepat']) * 100 : 50; @endphp
        <div class="rk-nilai"><b>{!! preg_replace('/ (hari|jam|menit)/', ' <small>$1</small>', e($lama($respons['rata']))) !!}</b><span class="rk-vis rk-rentang" role="img" aria-label="Rata-rata di antara tercepat dan terlama"><i style="left:{{ round(max(0, min(100, $posisiRata)), 1) }}%"></i></span></div>
        <p class="rk-kecil rk-lg rk-lg-sen"><span title="Tercepat {{ $lama($respons['cepat']) }}">{!! $ik('kilat', 15, '#1B8A53') !!}<span class="sr-only">Tercepat </span>{{ str_replace('menit', 'mnt', $lama($respons['cepat'])) }}</span><span title="Terlama {{ $lama($respons['lama']) }}">{!! $ik('pasir', 15, '#C2410C') !!}<span class="sr-only">Terlama </span>{{ str_replace('menit', 'mnt', $lama($respons['lama'])) }}</span></p>
        <p class="rk-kecil rk-kpi-ket">{{ ucfirst($rk['label']) }}</p>
      @endif
    </section>
    @endif
  </div>

  <div class="rk-utama">
    @if ($grafik)
    {{-- Bawaan: kurva gabungan semua alert dalam cakupan. Kurva satu alert dibuka lewat daftar di sebelahnya (?isu=). --}}
    <section class="{{ $terpilih ? 'rk-kendali' : 'fd-card rk-kartu rk-tren' }}" id="rk-grafik" aria-labelledby="rk-grafik-judul">
      @if ($terpilih)
      <div class="rk-kendali-kepala">
        <p class="rk-eyebrow">@if ($barisTerpilih)Urutan {{ $barisTerpilih['peringkat'] }} · @endif{{ $wilayahIsu($terpilih) }} · {{ $nomorAlert($terpilih) }}</p>
        <a class="rk-pil" href="/ringkasan{{ $periodeKueri ? '?'.$periodeKueri : '' }}#rk-grafik">Grafik gabungan</a>
      </div>
      @endif
      @if ($terpilih)
        <h2 id="rk-grafik-judul" title="{{ $terpilih->judul() }}">{{ $terpilih->judul() }}</h2>
        @php
          // Alasan saran dalam satu kalimat, dari aturan yang sama dengan LacakLevel::putusan().
          $pIsu = $grafik['prakiraan'];
          $lajuIsu = number_format(abs((float) ($pIsu['per_jam'] ?? 0)), 1, ',', '.');
          $alasanIsu = match ($putusan['kode']) {
            'tangani' => ($pIsu['ke'] ?? null) ? 'skor naik '.$lajuIsu.' per jam dan diperkirakan mencapai '.$pIsu['ke']->label().' dalam sekitar '.$pIsu['jam'].' jam' : 'skor naik '.$lajuIsu.' per jam di level '.$terpilih->level->label(),
            'pantau' => 'skor naik '.$lajuIsu.' per jam',
            'mereda' => (float) ($pIsu['per_jam'] ?? 0) < 0 ? 'skor turun '.$lajuIsu.' per jam' : 'skor tidak naik lagi sejak perkiraan puncaknya',
            'tahan' => $pIsu === null ? 'jejaknya belum sampai satu jam, arahnya belum terbaca' : 'tidak naik dan tidak turun pada pengukuran terakhir',
            default => 'skor baru dicatat sekali',
          };
        @endphp
        <p class="rk-putus"><b class="rk-status is-{{ $putusan['kode'] }}">{{ $putusan['label'] }}</b><span>Saran sistem · {{ $putusan['fase'] }}: {{ $alasanIsu }}.</span>@if (array_key_exists('komentar', $terpilih->faktor ?? []))<button type="button" class="rk-teks" popovertarget="rk-skor-asal">Dari mana skor ini?</button>@endif</p>
        @if (array_key_exists('komentar', $terpilih->faktor ?? []))
          {{-- Rincian hitungan skor, sama dengan "Dari mana skor berasal" di halaman alert; popover supaya tata letak kartu tidak berubah. --}}
          @php
            $bobotPakai = \App\Services\Ews\SkorEws::bobotEfektif($terpilih->faktor);
            $angkaSkor = fn ($n) => preg_replace('/,0$/', '', number_format($n, 1, ',', '.'));
          @endphp
          <div popover id="rk-skor-asal" class="rk-skor-asal">
            <h3>Dari mana skor {{ number_format($terpilih->skor, 0, ',', '.') }}% berasal</h3>
            <p>Skor adalah jumlah poin empat indikator. Tiap indikator punya jatah poin (bobot) dan terisi sesuai seberapa besar sisi negatifnya.</p>
            <ul>
              @foreach (['narasi' => ['Narasi negatif', 'seberapa keras isi postingan negatifnya'], 'komentar' => ['Komentar negatif', 'porsi komentar yang negatif'], 'tayangan' => ['Tayangan', 'tayangan postingan negatif dibanding batas level Tinggi'], 'share' => ['Interaksi', 'interaksi di postingan negatif dibanding batas level Tinggi']] as $kode => [$nama, $arti])
                @php $porsi = $terpilih->faktor[$kode] ?? null; $jatah = ($bobotPakai[$kode] ?? 0) * 100; @endphp
                <li><span><b>{{ $nama }}</b><small>{{ $arti }}</small></span>@if ($porsi === null)<strong>—</strong><small>belum ada data, jatahnya dibagi ke indikator lain</small>@else<strong>{{ $angkaSkor($jatah * (float) $porsi) }}<small> dari {{ $angkaSkor($jatah) }} poin</small></strong>@endif</li>
              @endforeach
            </ul>
            <p>Level tidak hanya dari skor. Kritis juga butuh bukti isi yang berat dan jangkauan yang luas, jadi skor tinggi bisa tetap berlevel Tinggi.</p>
          </div>
        @endif
      @else
        @include('partials.grafik-tren-topik', ['tren' => $trenTopik])
      @endif
      @if ($terpilih)
      @include('partials.grafik-jejak', ['gelap' => false, 'gjLevel' => $terpilih->level?->value, 'tanpaCerita' => true, 'gjLebar' => 300, 'gjTinggi' => 220, 'gjRegang' => true])
      @endif
      @if ($terpilih)
        <div class="rk-kaki">
          @if ($nilaiTerpilih)
            <p class="rk-jejak">Level sejak tiket dibuat:
              @foreach (collect([$nilaiTerpilih['awal'], $nilaiTerpilih['puncak'], $nilaiTerpilih['akhir']])->unique()->values() as $i => $lv)@if ($i > 0)<span aria-hidden="true">→</span>@endif<span class="badge {{ $lv->kelasBadge() }}">{{ $lv->label() }}</span>@endforeach
              <b>· {{ $labelNilai[$nilaiTerpilih['nilai']] }}</b>
            </p>
          @else
            <p class="rk-jejak">Belum punya tiket, jadi hasil penanganan belum dinilai.</p>
          @endif
          @if ($bolehAlarm)<a href="/alarm?id={{ $terpilih->id }}">Buka sentimen ini →</a>@endif
        </div>
      @endif
    </section>
    @endif

    @php $labelRk = mb_strtolower(mb_substr($rk['label'], 0, 1)).mb_substr($rk['label'], 1); @endphp
    {{-- Data level Rendah/Sedang yang postingannya ditandai naik cepat oleh Pantau viral tetapi belum viral (DashboardService::topikPotensiViral). --}}
    @php
      // Rincian hitungan untuk tooltip: rumus PotensiViral, tanda naik cepat (PantauViral::naikCepat), dan batas viral (DashboardService::topikPotensiViral).
      $pv = config('ews.pantau');
      $pvBatas = $potensiViral['batas'];
      $pvAturan = 'Rumus: masuk bila postingan dinilai Autonomus perlu ditangani Polri, belum viral (interaksi di bawah '.$angka($pvBatas['interaksi']).', tayangan paling banyak '.$angka($pvBatas['tayangan']).'), dan naik cepat menurut salah satu:'
        ."\n1. Pada laju sejak terbit (angka sekarang ÷ umur dalam jam, minimal 1 jam), interaksi atau tayangan diperkirakan sampai batas viral dalam {$pv['proyeksi_jam']} jam."
        ."\n2. Ditandai naik cepat saat dicek ulang: dalam satu kali cek, interaksi bertambah minimal ".$angka($pv['kenaikan_interaksi'])." dan {$pv['kali_lipat']}× lipat, atau tayangan bertambah minimal ".$angka($pv['kenaikan_tayangan'])." dan {$pv['kali_lipat']}× lipat."
        ."\nUrutan: paling cepat sampai batas viral, lalu jumlah postingan.";
      $pvJudul = fn (array $v) => implode("\n", array_filter([
        $v['label'],
        $angka($v['naik']).' postingan memenuhi rumus · interaksi tertinggi '.$angka($v['interaksi']).' dari '.$angka($pvBatas['interaksi']),
        $v['terakhir'] ? 'Terakhir ditandai naik cepat: '.\App\Support\Zona::waktu($v['terakhir'], 'j M, H.i') : null,
        '', $pvAturan,
      ], fn ($baris) => $baris !== null));
    @endphp
    <section class="fd-card rk-kartu rk-viral" aria-labelledby="rk-viral-judul" title="Data level Rendah dan Sedang dengan postingan yang perlu ditangani Polri dan lajunya menuju viral, tetapi belum viral.&#10;{{ $pvAturan }}">
      <div class="rk-kepala"><h2 id="rk-viral-judul">@if ($potensiViral['daftar'] !== [])<button type="button" class="rk-teks rk-judul-aksi" data-rk-rinci="rk-viral-rinci" aria-label="Data Potensi Viral" title="Buka rincian {{ $angka($potensiViral['jumlah']) }} data potensi viral"><span class="rk-judul-teks">Data Potensi Viral</span> {!! $ik('chevron', 14) !!}</button>@else Data Potensi Viral @endif</h2>@if ($potensiViral['jumlah'] > 0)<span class="rk-cip rk-cip-kanan is-jingga">{{ $angka($potensiViral['jumlah']) }} data</span>@else<span class="rk-cip rk-cip-kanan is-netral" title="Postingan level Rendah/Sedang yang belum viral, terambil atau ditandai naik cepat {{ $labelRk }}">{{ $angka($potensiViral['pantau']['dipantau']) }} dipantau</span>@endif</div>
      <div class="rk-viral-isi">
        @if ($potensiViral['daftar'] === [])
          {{-- Kosong: tunjukkan sampai mana postingan tersaring (DashboardService::pantauPotensiViral), bukan ruang kosong. --}}
          @php $pvP = $potensiViral['pantau']; @endphp
          <p class="rk-viral-kosong">Belum ada data yang menuju viral.</p>
          <ul class="rk-viral-baris is-pantau">
            <li title="Dinilai Autonomus perlu ditangani Polri."><span class="rk-vi">{!! $ik('peringatan', 16, '#DC2626') !!}<span class="nm">Perlu ditangani Polri</span><b class="num">{{ $angka($pvP['perlu_polri']) }}</b></span></li>
            <li title="Ditandai naik cepat saat dicek ulang, apa pun penilaian Autonomus-nya."><span class="rk-vi">{!! $ik('naik', 16, '#EA580C') !!}<span class="nm">Ditandai naik cepat</span><b class="num">{{ $angka($pvP['naik_cepat']) }}</b></span></li>
          </ul>
        @else
          {{-- Sedikit data: judul utuh sampai dua baris dengan level di bawahnya, supaya tinggi kartu terisi informasi, bukan jarak kosong. --}}
          @php $pvKartu = array_slice($potensiViral['daftar'], 0, 5); $lega = count($pvKartu) <= 3; @endphp
          <ol class="rk-viral-baris{{ $lega ? ' is-lega' : '' }}">
            @foreach ($pvKartu as $v)
              <li><{!! $bolehAlarm ? 'a href="'.e($v['tautan']).'"' : 'span' !!} class="rk-vi" title="{{ $pvJudul($v) }}">{!! $ik('naik', 16, '#EA580C') !!}<span class="nm">{{ $v['label'] }}</span><span class="rk-vi-meta">@if ($v['level'])<span class="badge {{ $v['level']->kelasBadge() }}">{{ $v['level']->label() }}</span>@endif</span></{{ $bolehAlarm ? 'a' : 'span' }}></li>
            @endforeach
          </ol>
        @endif
      </div>
    </section>

    {{-- Peta dan daftar per wilayah menjawab pertanyaan yang sama (di mana alertnya), jadi berbagi satu kartu lewat tombol pilih. --}}
    <section class="fd-card rk-kartu rk-sebaran" aria-labelledby="rk-peta-judul">
      <div class="rk-kepala">
        <h2 id="rk-peta-judul">Sebaran<small>sentimen per {{ $wilayah['tingkat'] }}</small></h2>
        <div class="rk-pilih" role="radiogroup" aria-label="Tampilan sebaran">
          <label><input type="radio" name="rk-sebaran" value="peta" checked><span>Peta</span></label>
          <label><input type="radio" name="rk-sebaran" value="wilayah"><span>Per {{ $wilayah['tingkat'] }}</span></label>
        </div>
      </div>
      <div class="rk-sebaran-isi" data-rk-sebaran="peta">
        <div id="rk-peta" data-titik="{{ json_encode($titikPeta) }}" data-bingkai="{{ json_encode($bingkaiPeta) }}" role="region" aria-label="Peta sebaran sentimen per {{ $wilayah['tingkat'] }}"></div>
        {{-- Legenda dan tautan di kaki panel peta, bukan di kepala kartu: kepala sama persis di kedua tab, jadi kartu tidak berubah saat ditukar. --}}
        <div class="rk-kecil rk-sebaran-kaki"><span class="rk-peta-leg"><span><i style="background:#DC2626"></i>Kritis</span><span><i style="background:#EA580C"></i>Tinggi</span><span><i style="background:#132B66"></i>Sedang/Rendah</span></span>@if ($pengguna->punyaHak(\App\Enums\Hak::MenuPeta))<a class="rk-peta-penuh" href="/peta?{{ http_build_query(['sentimen' => 'negatif', 'dari' => $rk['dari'], 'sampai' => $rk['sampai']]) }}">Peta lengkap {!! $ik('chevron', 12) !!}</a>@endif</div>
      </div>
      <div class="rk-sebaran-isi" data-rk-sebaran="wilayah">
        <div class="rk-gulir" role="region" aria-label="Sentimen per {{ $wilayah['tingkat'] }}" tabindex="0">{!! $bar($barisWilayah) !!}</div>
        <p class="rk-kecil rk-sebaran-kaki">Termasuk satuan di bawahnya, terbanyak dulu.</p>
      </div>
    </section>

    {{-- Alert per level: satu baris per level (ikon, nama, bilah sebanding jumlah, angka); ringkasan di bawahnya. --}}
    @php
      $warnaLevel = ['kritis' => '#DC2626', 'tinggi' => '#EA580C', 'sedang' => '#EAB308', 'rendah' => '#16A34A'];
      $perLevel = array_reverse($ew['per_level'], true);
      $genting = ($ew['per_level']['tinggi'] ?? 0) + ($ew['per_level']['kritis'] ?? 0);
      $maksLevel = max(1, ...array_values($perLevel));
    @endphp
    <section class="fd-card rk-kartu rk-level" aria-labelledby="rk-level-judul">
      <div class="rk-kepala"><h2 id="rk-level-judul">Level sentimen {{ $labelRk }}</h2></div>
      <div class="rk-lvl-isi">
        <ul class="rk-lvl-baris">
          @foreach ($perLevel as $kode => $jumlah)
            <li><{!! $bolehAlarm ? 'a href="'.e($keAlarm(['level' => $kode, 'verifikasi' => 'semua'])).'"' : 'span' !!} class="rk-lvi">@include('partials.ikon-level', ['ilKode' => $kode, 'ilU' => 18, 'ilWarna' => null, 'ilLabel' => null])<span class="nm">{{ \App\Enums\LevelIsu::from($kode)->label() }}</span><span class="bar" aria-hidden="true"><i style="width:{{ round($jumlah / $maksLevel * 100, 1) }}%;background:{{ $warnaLevel[$kode] ?? '#94A3B8' }}"></i></span><b class="num">{{ $angka($jumlah) }}</b></{{ $bolehAlarm ? 'a' : 'span' }}></li>
          @endforeach
        </ul>
        <p class="rk-lvl-ringkas">@if ($totalAlert > 0)Total {{ $angka($totalAlert) }} sentimen · {{ $angka($genting) }} perlu perhatian @else Belum ada sentimen {{ $labelRk }} @endif</p>
      </div>
    </section>

    @if ($kuota)
    {{-- Pemakaian kredit (Mabes): yang ditampilkan bagian yang TERPAKAI; angka kredit sama dengan halaman Kredit; tanpa nominal. --}}
    @php
      $rb = fn (float $n) => number_format($n, 0, ',', '.');
      // Angka ringkas agar muat di panel kecil: 867, 12 rb, 1,2 jt.
      $ringkasAngka = function (int $n) use ($rb) {
        if ($n < 10000) return $rb($n);
        return $n < 1000000 ? $rb(floor($n / 1000)).' rb' : number_format(floor($n / 100000) / 10, 1, ',', '.').' jt';
      };
      $ap = $kuota['apify']; $ah = $kuota['apify_hari'] ?? null; $au = $kuota['autonomus'];
      $persenAu = $au['kuota'] > 0 ? min(100, $au['terpakai'] / $au['kuota'] * 100) : null;
      $pct = fn (float $n) => number_format($n, 0, ',', '.').'%';
      // Tanggal hari ini menurut zona waktu pengguna (Zona::waktu sudah menambah label WIB/WITA/WIT).
      $perHariIni = 'per '.\App\Support\Zona::waktu(now(), 'j M Y');
      $diambilApify = $ah['diambil_pada'] ?? $ap['diambil_pada'] ?? null;
      // [nama, persen terpakai (null = tanpa bar), teks besar, satuan kecil di sebelahnya, keterangan di bawah nama, tooltip]
      $barisKuota = [
        ['Pengambilan data', $ah ? (float) $ah['persen'] : null, $ah ? $pct((float) $ah['persen']) : '—', null,
          $ah ? 'terpakai · sisa '.$pct(100 - (float) $ah['persen']).' · '.$perHariIni : 'belum ada pengambilan · '.$perHariIni,
          ($ah ? 'Sisa '.$rb($ah['sisa']).' dari '.$rb($ah['batas']).' kredit hari ini. ' : '')
            .'Batas kredit per hari mengikuti Parameter › Batas kredit. '.($diambilApify ? 'Angka akun pengambilan data, diperbarui '.\App\Support\Zona::waktu(\Illuminate\Support\Carbon::parse($diambilApify), 'd M, H.i') : '')],
        // Bila ada kuota harian, yang tampil bagian terpakainya. Tanpa kuota, jumlah panggilan.
        ['Autonomus', $persenAu, $persenAu !== null ? $pct($persenAu) : $ringkasAngka($au['terpakai']), $persenAu !== null ? null : 'panggilan',
          $persenAu !== null ? 'terpakai · sisa '.$pct(100 - $persenAu).' · '.$perHariIni : 'panggilan hari ini · '.$perHariIni,
          ($persenAu !== null ? 'Sisa '.$rb(max(0, $au['kuota'] - $au['terpakai'])).' dari '.$rb($au['kuota']).' panggilan hari ini. ' : '')
            .'Jumlah panggilan ke Autonomus hari ini (WIB). Kuota harian diatur di Sistem › Autonomus.'],
      ];
      // Kartu kredit (PerkiraanKredit::kartu, sama dengan halaman Kredit) menggantikan hitungan harian di atas: tiap bagian dalam
      // kredit dan persen dari batas bersama, ditambah total dan sisanya. Tanggalnya selalu hari ini.
      $kuotaTangan = $kuota['kartu'] ?? null;
      if ($kuotaTangan) {
        $perKuota = 'per '.now(\App\Support\Zona::nama())->translatedFormat('j M Y');
        $batasTangan = max(1, $kuotaTangan['batas']);
        $totalTangan = 0;
        $barisKuota = [];
        foreach (['Pengambilan data' => $kuotaTangan['apify'], 'Autonomus' => $kuotaTangan['autonomus']] as $namaTangan => $kreditTangan) {
          $totalTangan += $kreditTangan;
          $persenTangan = min(100, $kreditTangan / $batasTangan * 100);
          $barisKuota[] = [$namaTangan, $persenTangan, $pct($persenTangan), null, $rb($kreditTangan).' kredit terpakai', null];
        }
        $persenTangan = min(100, $totalTangan / $batasTangan * 100);
        $barisKuota[] = ['Total', $persenTangan, $pct($persenTangan), null, null, null];
      }
      // Isi panel (satu tata letak untuk bulanan dan harian): angka besar, teks samping, bar bertumpuk, legenda.
      if ($kuotaTangan) {
        $ktAda = true; $ktPersen = $persenTangan; $ktBesar = $pct($persenTangan);
        $ktSisa = 'sisa '.$rb(max(0, $batasTangan - $totalTangan)).' dari '.$rb($batasTangan).' kredit'; $ktTgl = $perKuota;
        $ktA = min(100, $kuotaTangan['apify'] / $batasTangan * 100);
        $ktB = min(100 - $ktA, $kuotaTangan['autonomus'] / $batasTangan * 100);
        $ktAria = 'Kredit terpakai '.round($persenTangan).' persen dari batas bulan ini';
        $ktLeg = [];
        foreach (['a' => ['Pengambilan data', $kuotaTangan['apify']], 'b' => ['Autonomus', $kuotaTangan['autonomus']]] as $kKt => [$nKt, $vKt]) {
          $ktLeg[] = [$kKt, $nKt, $rb($vKt).' kredit · ', $pct(min(100, $vKt / $batasTangan * 100)), 'Kredit '.$nKt.' terpakai bulan ini'];
        }
      } else {
        // Harian: pengambilan data dalam persen batas harian, Autonomus dalam panggilan (satuan beda, tidak ditumpuk di bar).
        $ktAda = $ah !== null; $ktPersen = $ah ? (float) $ah['persen'] : null;
        $ktBesar = $ah ? $pct($ktPersen) : '—';
        $ktSisa = $ah ? 'sisa '.$rb($ah['sisa']).' dari '.$rb($ah['batas']).' kredit' : 'belum ada pengambilan'; $ktTgl = ''; // hari ini sudah tertulis di judul kartu
        $ktA = $ktPersen !== null ? max(0, min(100, $ktPersen)) : 0; $ktB = 0;
        $ktAria = $ah ? 'Kredit pengambilan data terpakai '.round($ktPersen).' persen hari ini' : 'Belum ada pengambilan data hari ini';
        $ktLeg = [
          ['a', 'Pengambilan data', null, $ah ? $rb($ah['batas'] - $ah['sisa']).' kredit' : '—', $barisKuota[0][5]],
          ['b', 'Autonomus', null, $ringkasAngka($au['terpakai']).' panggilan', $barisKuota[1][5]],
        ];
      }
      // Hampir habis bila sisa salah satunya tinggal 20% atau kurang (hanya baris yang punya persen).
      $hampirHabis = collect($barisKuota)->contains(fn ($r) => $r[1] !== null && 100 - $r[1] <= 20);
    @endphp
    {{-- Menyegarkan diri saat snapshot pemakaian berganti (kredit-segar.js, dimuat di tumpukan skrip). --}}
    <section class="fd-card rk-kartu rk-kuota" id="rk-kuota-kartu" data-kredit-segar="{{ route('kredit.tanda') }}" data-tanda="{{ $diambilApify }}" aria-labelledby="rk-kuota">
      <div class="rk-kepala"><h2 id="rk-kuota">Pemakaian kredit {{ $kuotaTangan ? 'bulan' : 'hari' }} ini</h2>@if ($hampirHabis)<span class="rk-cip is-merah rk-cip-habis">{!! $ik('peringatan', 13) !!}Hampir habis</span>@endif</div>
      <div class="rk-kt">
        @php
          $ktKelas = $ktPersen !== null && $ktPersen >= 100 ? ' is-habis' : ($hampirHabis ? ' is-hampir' : '');
          $ktPa = $ktPersen !== null ? round(min(100, $ktA), 2) : 0; $ktPb = $ktPersen !== null ? round(min(100 - $ktPa, $ktB), 2) : 0;
        @endphp
        <div class="rk-kt-alat{{ $ktKelas }}" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($ktPersen ?? 0) }}" aria-label="{{ $ktAria }}">
          <div class="rk-kt-gauge"><svg class="rk-kt-busur" viewBox="0 0 120 66" aria-hidden="true"><path class="trek" pathLength="100" d="M10 60 A50 50 0 0 1 110 60"/><path class="a" pathLength="100" stroke-dasharray="{{ $ktPa }} 101" d="M10 60 A50 50 0 0 1 110 60"/><path class="b" pathLength="100" stroke-dasharray="0 {{ $ktPa }} {{ $ktPb }} 101" d="M10 60 A50 50 0 0 1 110 60"/></svg>
          <b class="rk-kt-p">{{ $ktBesar }}@if ($ktAda)<small>terpakai</small>@endif</b></div>
        </div>
        <p class="rk-kt-sisa"@if ($ktTgl === '') title="{{ $perHariIni }}"@endif>{{ $ktSisa }}@if ($ktTgl !== '') <span class="rk-kt-tgl">{{ $ktTgl }}</span>@endif</p>
        <ul class="rk-kt-leg">
          @foreach ($ktLeg as [$kelasKt, $namaKt, $krKt, $nilaiKt, $ketKt])
            <li @if ($ketKt) title="{{ $ketKt }}" @endif><span class="nm"><i class="{{ $kelasKt }}" aria-hidden="true"></i>{{ $namaKt }}</span><span class="v">@if ($krKt)<span class="kr">{{ $krKt }}</span>@endif<span>{{ $nilaiKt }}</span></span></li>
          @endforeach
        </ul>
      </div>
    </section>
    @elseif ($statusSistem)
    @php
      $ss = $statusSistem;
      $hariLainSistem = fn ($w) => ! \Illuminate\Support\Carbon::parse($w)->setTimezone(\App\Support\Zona::nama())->isSameDay(now(\App\Support\Zona::nama()));
      $barisSistem = [
        ['Data terakhir masuk', $ss['terakhir'] && $hariLainSistem($ss['terakhir']) ? \Illuminate\Support\Carbon::parse($ss['terakhir'])->setTimezone(\App\Support\Zona::nama())->translatedFormat('j M').' · '.$ss['umur'] : ($ss['umur'] ?? 'belum ada data'), $ss['terakhir'] ? \App\Support\Zona::waktu($ss['terakhir'], 'H.i') : '—'],
        $ss['jeda']
          ? ['Pengambilan dijeda', 'sampai '.$ss['jeda']->setTimezone(\App\Support\Zona::nama())->translatedFormat('j M'), \App\Support\Zona::waktu($ss['jeda'], 'H.i')]
          : ($ss['berikut']
            ? ['Pengambilan berikutnya', 'otomatis '.$ss['interval'], \App\Support\Zona::waktu($ss['berikut'], 'H.i')]
            : ['Pengambilan otomatis', 'terjadwal', $ss['interval']]),
      ];
    @endphp
    <section class="fd-card rk-kartu rk-kuota rk-sistem" aria-labelledby="rk-sistem">
      <div class="rk-kepala"><h2 id="rk-sistem">Status sistem</h2>@if ($ss['normal'])<span class="rk-cip is-hijau rk-cip-habis">Berjalan normal</span>@else<span class="rk-cip is-jingga rk-cip-habis">{!! $ik('peringatan', 13) !!}Perlu perhatian</span>@endif</div>
      <div class="rk-krs">
        @foreach ($barisSistem as [$namaSistem, $rinciSistem, $besarSistem])
          <div class="rk-kr"><div class="rk-kr-atas"><span class="rk-kr-nm"><b>{{ $namaSistem }}</b><small>{{ $rinciSistem }}</small></span><span class="rk-kr-p">{{ $besarSistem }}</span></div></div>
        @endforeach
        @unless ($ss['normal'])<p class="rk-sistem-cat">Data belum diperbarui sesuai jadwal, jadi angka di halaman ini mungkin belum yang terbaru.</p>@endunless
      </div>
    </section>
    @endif
  </div>
</div>

<dialog class="rk-dialog" id="rk-rinci" aria-labelledby="rk-rinci-judul">
  <div class="rk-dialog-kepala"><h2 id="rk-rinci-judul" data-rk-judul>Rincian data</h2><span class="rk-dialog-sejak">{{ ucfirst($rk['label']) }}</span><form method="dialog"><button class="fd-btn-outline">Tutup</button></form></div>
{{-- Statistik sentimen: isinya (filter periode + angka) dimuat ulang lewat fetch ke /ringkasan/sentimen; tombol "Rincian data lainnya" di luar bagian yang diganti. --}}
<section class="fd-card pc-card" id="rk-sentimen-rinci" aria-labelledby="rk-sentimen-rinci-judul">
  <div data-rk-sentimen-isi>@include('ringkasan._sentimen')</div>
  {{-- Klik topik penyumbang: ringkasan topiknya dimuat ke sini, sama dengan Topik teramai (10 Des 2026). Di luar data-rk-sentimen-isi supaya tidak ikut ditukar. --}}
  @if ($bolehAlarm)
  <div class="rk-ks" data-rk-kasus hidden>
    <div class="rk-ks-bilah"><button type="button" class="fd-btn fd-btn-hijau" data-rk-kasus-kembali>← Kembali ke sentimen</button><a class="fd-btn fd-btn-primary" data-rk-kasus-lanjut href="/alarm">Lanjut penanganan →</a></div>
    <div class="rk-ks" data-rk-kasus-isi aria-live="polite"></div>
  </div>
  @endif
  <button type="button" class="rk-lainnya" data-rk-lainnya aria-expanded="false"><span data-rk-lainnya-teks>Lihat rincian data lainnya</span><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
</section>
{{-- Asal angka kartu Alert (4 Des 2026): apa yang dihitung, per level, dan per status verifikasi. --}}
<section class="fd-card pc-card" id="rk-alert-rinci" aria-labelledby="rk-alert-rinci-judul">
  <div class="pc-kepala"><div><h2 id="rk-alert-rinci-judul">{{ $angka($totalAlert) }} sentimen</h2>
    <p>Sentimen dalam wilayah Anda yang dibuat {{ $rk['periode'] === 'hari' ? 'hari ini' : $rk['label'] }}, yang negatif saja, semua level, termasuk yang sudah diverifikasi atau diabaikan. Satu sentimen berasal dari satu postingan atau satu kumpulan postingan yang sama.</p></div>
    @if ($bolehAlarm)<a class="fd-btn-outline" href="{{ $keAlarm(['verifikasi' => 'semua'] + $semuaLevel) }}">Lihat semua sentimen</a>@endif</div>
  {{-- Baris bergambar: ikon, nama, bilah tebal selebar bagiannya dari total, jumlah dan persen; seluruh baris tautan bila boleh. --}}
  @php
    $ikSt = ['menunggu' => ['#D97706', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'], 'dikirim' => ['#2563EB', '<path d="M22 2 11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>'], 'tidak_relevan' => ['#94A3B8', '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>']];
    $baris = function ($ikon, $nama, $n, $total, $warna, $href) use ($angka) {
        $pct = $total > 0 ? round($n / $total * 100) : 0;
        $isi = '<span class="rk-lv-ik">'.$ikon.'</span><span class="rk-lv-nama">'.e($nama).'</span><span class="rk-lv-bar"><i style="width:'.($total > 0 ? round($n / $total * 100, 1) : 0).'%;background:'.$warna.'"></i></span><span class="rk-lv-n"><b>'.$angka($n).'</b><small>'.$pct.'%</small></span>';
        return $href ? '<a class="rk-lv-baris" href="'.e($href).'">'.$isi.'</a>' : '<div class="rk-lv-baris">'.$isi.'</div>';
    };
    $warnaLv = ['kritis' => '#DC2626', 'tinggi' => '#EA580C', 'sedang' => '#EAB308', 'rendah' => '#16A34A'];
    $lvUrut = collect(\App\Enums\LevelIsu::cases())->reverse()->values();
    $totalLv = $lvUrut->sum(fn ($l) => $ew['per_level'][$l->value] ?? 0);
    $totalSt = array_sum($ew['per_status_verifikasi']);
  @endphp
  <h3 class="rk-alert-sub">Menurut level</h3>
  <div class="rk-lv-tumpuk" aria-hidden="true">@foreach ($lvUrut as $l)@if (($ew['per_level'][$l->value] ?? 0) > 0)<i style="flex:{{ $ew['per_level'][$l->value] }};background:{{ $warnaLv[$l->value] ?? '#64748B' }}"></i>@endif @endforeach</div>
  <div class="rk-lv-daftar">@foreach ($lvUrut as $l){!! $baris(view('partials.ikon-level', ['ilKode' => $l->value, 'ilU' => 22, 'ilWarna' => null, 'ilLabel' => null])->render(), $l->label(), $ew['per_level'][$l->value] ?? 0, $totalLv, $warnaLv[$l->value] ?? '#64748B', $bolehAlarm ? $keAlarm(['level' => $l->value, 'verifikasi' => 'semua']) : null) !!}@endforeach</div>
  <h3 class="rk-alert-sub">Menurut status pemeriksaan</h3>
  {{-- Baris status menghitung semua sentimen (antrean kerja), bukan hanya yang negatif seperti judul dan level di atas (keputusan 10 Des 2026). --}}
  <p class="rk-kecil">Bagian ini menghitung semua sentimen ({{ $angka($totalSt) }}), termasuk yang tidak negatif.</p>
  <div class="rk-lv-daftar">@foreach ($ew['per_status_verifikasi'] as $kode => $n){!! $baris('<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="'.$ikSt[$kode][0].'" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$ikSt[$kode][1].'</svg>', \App\Enums\StatusVerifikasi::from($kode)->label(), $n, $totalSt, $ikSt[$kode][0], $bolehAlarm ? $keAlarm(['verifikasi' => $kode]) : null) !!}@endforeach</div>
</section>
{{-- Rincian waktu respons: tiket Tertangani pada periode kartu, dalam cakupan akun. --}}
@if ($bolehTiket)
@php
  $rr = $rinciRespons;
  $puncakRr = max(1, (int) ($rr['terlama']['detik'] ?? 1));
  $kotakRr = fn ($d) => $d ? '<a class="pc-tautan" href="/tiket/'.$d['tiket']->id.'">'.e($d['tiket']->nomor).'</a>' : '';
@endphp
<section class="fd-card pc-card rk-wr" id="rk-respons-rinci" aria-labelledby="rk-respons-rinci-judul">
  @if ($respons['jumlah'] === 0)
    <p class="rk-top-ket" id="rk-respons-rinci-judul">Belum ada tiket yang selesai ditangani pada periode ini.</p>
  @else
    <p class="rk-top-ket" id="rk-respons-rinci-judul">Dari tiket ditugaskan sampai diajukan, dari {{ $angka($respons['jumlah']) }} tiket yang selesai ditangani.</p>
    <div class="rk-wr-ubin">
      <div><small>Rata-rata</small><b>{{ $lama($respons['rata']) }}</b></div>
      <div><small>Tercepat</small><b>{{ $lama($respons['cepat']) }}</b></div>
      <div><small>Terlama</small><b>{{ $lama($respons['lama']) }}</b></div>
    </div>
    <div class="rk-wr-dua">
      @foreach ([['Tercepat', $rr['tercepat']], ['Terlama', $rr['terlama']]] as [$namaRr, $dRr])
        <div class="rk-wr-kotak"><small>{{ $namaRr }}</small>
          <p>{!! $kotakRr($dRr) !!} <b>{{ $lama($dRr['detik']) }}</b></p>
          <p class="rk-wr-ket" title="{{ $dRr['tiket']->ringkasan }}">{{ \Illuminate\Support\Str::limit($dRr['tiket']->ringkasan, 70) }}</p>
          <p class="rk-wr-ket"><span class="rk-pil-polda">{!! $ik('pin', 12) !!}{{ $dRr['tiket']->satuanTujuan?->nama ?? '-' }}</span></p></div>
      @endforeach
    </div>
    <ol class="rk-wr-daftar">
      @foreach ($rr['daftar'] as $dRr)
        <li><span class="rk-wr-no">{!! $kotakRr($dRr) !!}</span><span class="rk-wr-judul" title="{{ $dRr['tiket']->ringkasan }}">{{ \Illuminate\Support\Str::limit($dRr['tiket']->ringkasan, 80) }}</span><span class="rk-wr-sat"><span class="rk-pil-polda">{!! $ik('pin', 12) !!}{{ $dRr['tiket']->satuanTujuan?->nama ?? '-' }}</span></span><span class="rk-wr-dur{{ $dRr['tiket']->lewatBatas() ? ' is-lewat' : '' }}" @if ($dRr['tiket']->lewatBatas()) title="Melewati batas waktu tiket" @endif>{{ $lama($dRr['detik']) }}</span><span class="rk-lv-bar"><i style="width:{{ round($dRr['detik'] / $puncakRr * 100, 1) }}%;background:{{ $dRr['tiket']->lewatBatas() ? '#DC2626' : '#16A34A' }}"></i></span></li>
      @endforeach
    </ol>
    @if ($rr['sisa'] > 0)<p class="pc-catatan">dan {{ $angka($rr['sisa']) }} lainnya.</p>@endif
  @endif
</section>
@endif
{{-- Rincian Data Potensi Viral: semua data yang lolos rumus pada periode Ringkasan, urutan sama dengan kartu (kartu hanya lima teratas). --}}
@if ($potensiViral['daftar'] !== [])
<section class="fd-card pc-card" id="rk-viral-rinci" aria-labelledby="rk-viral-rinci-judul">
  <p class="rk-top-ket" id="rk-viral-rinci-judul">{{ $angka($potensiViral['jumlah']) }} data level Rendah/Sedang {{ $rk['periode'] === 'hari' ? 'hari ini' : ($rk['periode'] === 'rentang' ? 'pada '.$rk['label'] : 'dalam '.$rk['label']) }} yang postingannya perlu ditangani Polri dan diperkirakan viral dalam {{ $pv['proyeksi_jam'] }} jam atau naik cepat, tetapi belum viral. Bilah = interaksi sekarang terhadap batas viral ({{ $angka($pvBatas['interaksi']) }}).</p>
  <ol class="rk-top rk-top-besar">
    @foreach ($potensiViral['daftar'] as $i => $v)
      <li title="{{ $pvJudul($v) }}"><span class="rk-top-no">{{ $i + 1 }}</span><span class="rk-top-nama">@if ($bolehAlarm)<a class="pc-tautan" href="{{ $v['tautan'] }}">{{ $v['label'] }}</a>@else{{ $v['label'] }}@endif</span>        <span class="rk-top-meta">@if ($v['level'])<span class="badge {{ $v['level']->kelasBadge() }}">{{ $v['level']->label() }}</span>@endif<span>{{ $angka($v['interaksi']) }} dari {{ $angka($pvBatas['interaksi']) }} interaksi</span>@if ($v['naik'] > 1)<span>{{ $angka($v['naik']) }} postingan naik cepat</span>@endif</span>
        <i style="--w:{{ min(100, round($v['interaksi'] / max(1, $pvBatas['interaksi']) * 100, 1)) }}%;background:linear-gradient(90deg,#EA580C var(--w),var(--c-line-2) var(--w))" aria-hidden="true"></i>
      </li>
    @endforeach
  </ol>
  @if ($potensiViral['jumlah'] > count($potensiViral['daftar']))<p class="pc-catatan">Menampilkan {{ count($potensiViral['daftar']) }} data teratas dari {{ $angka($potensiViral['jumlah']) }}.</p>@endif
  @if ($bolehAlarm)<p class="pc-catatan"><a class="pc-tautan" href="{{ $keAlarm(['viral' => 'potensi', 'verifikasi' => 'semua']) }}">Lihat lebih lanjut di Data Sentimen →</a></p>@endif
</section>
@endif
{{-- Sumber angka kartu Hasil penanganan dan Prakiraan 24 jam: dibuka dari tombol di kartunya. --}}
@if ($topTopik !== [])
<section class="fd-card pc-card" id="rk-top-rinci" aria-labelledby="rk-top-rinci-judul">
  <p class="rk-top-ket" id="rk-top-rinci-judul">Topik dengan postingan terbanyak {{ $rk['periode'] === 'hari' ? 'hari ini' : ($rk['periode'] === 'rentang' ? 'pada '.$rk['label'] : 'dalam '.$rk['label']) }}, lalu engagement tertinggi. Topik besar menggabungkan kasus yang serupa atau di wilayah yang sama.</p>
  @php $puncakTop = max(1, ...array_column($topTopik, 'total')); @endphp
  <ol class="rk-top rk-top-besar">
    @foreach ($topTopik as $i => $t)
      <li><span class="rk-top-no">{{ $i + 1 }}</span><span class="rk-top-nama">@if ($bolehAlarm)<a class="pc-tautan" href="{{ $t['tautan'] }}"@if (! str_starts_with($t['kode'], 'i')) data-rk-ringkas="/ringkasan/topik/{{ $t['kode'] }}{{ $periodeKueri ? '?'.$periodeKueri : '' }}"@endif>{{ $t['label'] }}</a>@else{{ $t['label'] }}@endif</span><b>{{ $angka($t['total']) }}</b>
        {{-- Baris kedua sejajar judul: level, ukuran, lalu tautan Ubah; daftar kasus selebar sisa baris di bawah bilah. --}}
        <span class="rk-top-meta">@if ($t['level'])<span class="badge {{ $t['level']->kelasBadge() }}">{{ $t['level']->label() }}</span>@endif<span>{{ $angka($t['total']) }} postingan {{ $rk['periode'] === 'hari' ? 'hari ini' : $rk['label'] }}</span></span>
        <i style="--w:{{ round($t['total'] / $puncakTop * 100, 1) }}%" aria-hidden="true"></i>
        @if ($t['kasus'] !== [])
          <details class="rk-top-kasus"><summary>{{ count($t['kasus']) }} kasus</summary>
            <ul>
              @foreach ($t['kasus'] as $k)
                <li>@if ($bolehAlarm)<a class="pc-tautan" href="{{ $k['tautan'] }}" data-rk-ringkas="/ringkasan/topik/{{ $k['kode'] }}{{ $periodeKueri ? '?'.$periodeKueri : '' }}">{{ $k['judul'] }}</a>@else<span>{{ $k['judul'] }}</span>@endif<span class="rk-top-kc"><em>{{ $angka($k['total']) }}</em>@if ($k['level'])<span class="badge {{ $k['level']->kelasBadge() }}">{{ $k['level']->label() }}</span>@endif</span></li>
              @endforeach
            </ul>
          </details>
        @endif
        {{-- Baca saja: postingan teratas topik ini, dari alert dalam cakupan pengguna (DashboardService::trenPerTopik), tanpa tombol respond. --}}
        @if ($t['berita'] !== [])
          <details class="rk-top-kasus"><summary>{{ count($t['berita']) }} postingan teratas</summary>
            <ol class="rk-tt-daftar">
              @foreach ($t['berita'] as $b)
                <li><span class="rk-tt-plat">{{ $b['platform'] }}</span><span class="rk-tt-teks">{{ $b['teks'] }}</span>@if ($b['tautan'])<a class="pc-tautan" href="{{ $b['tautan'] }}" target="_blank" rel="noopener">Buka</a>@endif</li>
              @endforeach
            </ol>
          </details>
        @endif
      </li>
    @endforeach
  </ol>
  {{-- Klik topik atau kasus di atas (8 Des 2026): ringkasannya dimuat ke sini dari /ringkasan/kasus/{id} dan daftar disembunyikan; "Lanjut penanganan" baru membuka halaman Data Sentimen. --}}
  @if ($bolehAlarm)
  <div class="rk-ks" data-rk-kasus hidden>
    <div class="rk-ks-bilah"><button type="button" class="fd-btn fd-btn-hijau" data-rk-kasus-kembali>← Kembali ke topik teramai</button><a class="fd-btn fd-btn-primary" data-rk-kasus-lanjut href="/alarm">Lanjut penanganan →</a></div>
    <div class="rk-ks" data-rk-kasus-isi aria-live="polite"></div>
  </div>
  @endif
</section>
@endif
@if ($bolehTiket && ($tiketDinilai ?? []) !== [])
<section class="fd-card pc-card" id="rk-hasil-rinci" aria-labelledby="rk-hasil-rinci-judul">
  <div class="pc-kepala"><div><h2 id="rk-hasil-rinci-judul">Tiket yang dinilai</h2><p>Level sentimen saat tiket dibuat, puncaknya, dan level terakhirnya.</p>
    {{-- Aturan nilai dilipat (4 Des 2026): tabelnya yang dibaca lebih dulu. --}}
    <details class="rk-aturan"><summary>Cara menilai hasil</summary><p>@include('partials.aturan-hasil')</p></details></div></div>
  <div style="overflow-x:auto">
    <table class="pc-tabel rk-tk">
      <thead><tr><th scope="col">Tiket</th><th scope="col">Tujuan</th><th scope="col">Saat dibuat</th><th scope="col">Puncak</th><th scope="col">Akhir</th><th scope="col">Hasil</th></tr></thead>
      <tbody>
        @foreach ($tiketDinilai as $n)
          <tr><th scope="row"><a class="pc-tautan" href="/tiket/{{ $n['tiket']->id }}">{{ $n['tiket']->nomor }}</a></th><td class="rk-k-polos rk-k-tujuan" data-label="Tujuan">{{ $n['tiket']->satuanTujuan?->nama ?? '—' }}</td>@foreach (['awal' => 'Saat dibuat', 'puncak' => 'Puncak', 'akhir' => 'Akhir'] as $kol => $namaKol)<td class="rk-k-atas" data-label="{{ $namaKol }}"><span class="rk-lvl is-{{ $n[$kol]->value }}">{{ $n[$kol]->label() }}</span></td>@endforeach<td class="rk-k-polos rk-k-hasil" data-label="Hasil"><span class="rk-hasil-cip" style="--w:{{ $warnaNilai[$n['nilai']] }}">{{ $labelNilai[$n['nilai']] }}</span></td></tr>
        @endforeach
      </tbody>
    </table>
  </div>
  @if ($dinilai > count($tiketDinilai))<p class="pc-catatan">Menampilkan {{ count($tiketDinilai) }} tiket terbaru dari {{ $angka($dinilai) }}.</p>@endif
</section>
@endif
@if (! $terpilih && $saw !== [])
<section class="fd-card pc-card" id="rk-prakira-rinci" aria-labelledby="rk-prakira-rinci-judul">
  <div class="pc-kepala"><div><h2 id="rk-prakira-rinci-judul">Asal perkiraan 24 jam</h2>
    <p>Dihitung dari perubahan 24 jam terakhir. Klik judul sentimen untuk melihat grafiknya.</p></div></div>
  {{-- Angka dulu, bukan kalimat (4 Des 2026): sekarang, besok, dan berapa yang akan naik level. --}}
  <div class="rk-angka-tiga">
    @if ($ubah !== null)
      <div><span>Sentimen Tinggi/Kritis sekarang</span><strong>{{ $angka(round($skorKini)) }}</strong></div>
      <div><span>Perkiraan besok jika tren berlanjut</span><strong><small>sekitar</small> {{ $angka(round($grafik['depan'])) }}</strong></div>
    @endif
    <div><span>Akan naik level</span><strong class="{{ $akanNaik > 0 ? 'is-naik' : '' }}">{{ $akanNaik }} <small>dari {{ count($saw) }} sentimen teratas</small></strong></div>
  </div>
  <div style="overflow-x:auto">
    <table class="pc-tabel rk-tk rk-tk-prakira">
      <thead><tr><th scope="col" class="num">No</th><th scope="col">Sentimen</th><th scope="col">Level sekarang</th><th scope="col">Arah skor</th></tr></thead>
      <tbody>
        @foreach (collect($saw)->sortByDesc(fn ($b) => ($b['prakiraan']['ke'] ?? null) !== null)->values() as $b)
          <tr><td class="num rk-k-polos rk-k-no" data-label="No">{{ $b['peringkat'] }}</td><th scope="row"><a class="pc-tautan" href="/ringkasan?isu={{ $b['isu']->id }}{{ $periodeKueri ? '&'.$periodeKueri : '' }}#rk-grafik">{{ \Illuminate\Support\Str::limit($b['isu']->judul(), 70) }}</a></th><td class="rk-k-polos rk-k-lvl" data-label="Level sekarang"><span class="rk-lvl is-{{ $b['isu']->level->value }}">{{ $b['isu']->level->label() }}</span></td>@php $lj = (float) ($b['prakiraan']['per_jam'] ?? 0); @endphp<td data-label="Arah skor" class="rk-k-polos rk-k-arah {{ ($b['prakiraan']['ke'] ?? null) !== null || $lj > 0 ? 'is-naik' : ($lj < 0 ? 'is-turun' : '') }}">@if (($b['prakiraan']['ke'] ?? null) !== null)<b>{{ $teksPrakiraan($b['prakiraan']) }}</b>@else{{ $teksPrakiraan($b['prakiraan']) }}@endif</td></tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>
@endif
@if ($grafik && $grafik['titik']->count() >= 2)
  @if (! $terpilih && isset($grafik['sumber']) && $grafik['prakiraan'] !== null)
    {{-- Kurva gabungan dalam angka, bukan kalimat (4 Des 2026): tiga kotak, lalu asal perubahan 24 jam. --}}
    @php
      $rkAngka = fn ($n) => number_format((float) $n, 0, ',', '.');
      $rkKini = (float) ($grafik['titik']->last()->skor ?? 0);
      $rkLaju = (float) ($grafik['prakiraan']['per_jam'] ?? 0);
      $rkUbah = array_sum(array_column($grafik['sumber'], 'poin'));
      $rkLalu = $rkKini - $rkUbah;
      $rkBagian = ['baru' => 'Sentimen baru', 'naik' => 'Sentimen naik', 'turun' => 'Sentimen turun', 'selesai' => 'Sentimen selesai'];
    @endphp
    <section class="fd-card pc-card" aria-labelledby="rk-cerita-judul">
      <div class="pc-kepala"><div><h2 id="rk-cerita-judul">Grafik gabungan dalam angka</h2><p>{{ $rkAngka($grafik['jumlah']) }} sentimen terbuka</p></div></div>
      <div class="rk-angka-tiga">
        <div><span>Sentimen Tinggi/Kritis sekarang</span><strong>{{ $rkAngka($rkKini) }}</strong></div>
        <div><span>Kecepatan 24 jam terakhir</span><strong class="{{ $rkLaju > 0 ? 'is-naik' : ($rkLaju < 0 ? 'is-turun' : '') }}">{{ $rkLaju > 0 ? '+' : ($rkLaju < 0 ? '−' : '') }}{{ number_format(abs($rkLaju), 1, ',', '.') }}<small> per jam</small></strong></div>
        <div><span>Perkiraan 24 jam lagi</span><strong><small>sekitar</small> {{ $rkAngka($grafik['depan']) }}</strong></div>
      </div>
      <p class="rk-ubah-judul">Perubahan 24 jam: <b class="{{ $rkUbah > 0 ? 'is-naik' : ($rkUbah < 0 ? 'is-turun' : '') }}">{{ $rkUbah > 0 ? '+' : ($rkUbah < 0 ? '−' : '') }}{{ $rkAngka(abs($rkUbah)) }}</b>@if ($rkLalu > 0) <span>({{ number_format(abs($rkUbah / $rkLalu * 100), 1, ',', '.') }}%)</span>@endif</p>
      <ul class="rk-ubah">
        @foreach ($rkBagian as $kode => $nama)
          @php $b = $grafik['sumber'][$kode] ?? ['alert' => 0, 'poin' => 0]; @endphp
          @if ($b['alert'])<li><span>{{ $nama }} <small>{{ $rkAngka($b['alert']) }}</small></span><b class="{{ $b['poin'] >= 0 ? 'is-naik' : 'is-turun' }}">{{ $b['poin'] >= 0 ? '+' : '−' }}{{ $rkAngka(abs($b['poin'])) }}</b></li>@endif
        @endforeach
      </ul>
      <p class="pc-catatan">Sentimen yang selesai atau tidak relevan tidak dihitung lagi.</p>
    </section>
  @else
    <section class="fd-card pc-card" aria-labelledby="rk-cerita-judul"><div class="pc-kepala"><div><h2 id="rk-cerita-judul">Arti grafik{{ $terpilih ? ' '.$nomorAlert($terpilih) : ' gabungan' }}</h2></div></div><ul>@foreach ($grafik['cerita'] as $kalimat)<li>{{ $kalimat }}</li>@endforeach</ul></section>
  @endif
@endif

<div class="pc-dua">
  <section class="fd-card pc-card" aria-labelledby="rk-verifikasi">
    <div class="pc-kepala"><div><h2 id="rk-verifikasi">Status verifikasi sentimen</h2><p>Sampai mana tiap sentimen diperiksa.</p></div></div>
    <div>{!! $bar(collect($ew['per_status_verifikasi'])->map(fn ($n, $kode) => [\App\Enums\StatusVerifikasi::from($kode)->label(), $n, $bolehAlarm ? $keAlarm(['verifikasi' => $kode]) : null])->values()->all()) !!}</div>
  </section>

  <section class="fd-card pc-card" aria-labelledby="rk-platform">
    <div class="pc-kepala"><div><h2 id="rk-platform">Postingan per platform</h2><p>Postingan yang terhubung ke sentimen dalam wilayah Anda, diambil {{ $rk['periode'] === 'hari' ? 'hari ini' : $rk['label'] }}.</p></div></div>
    <div>{!! $bar(collect($perPlatform)->map(fn ($n, $kode) => [\App\Enums\Platform::label((string) $kode), $n, null])->values()->all()) ?: '<p class="pc-kosong">Belum ada postingan.</p>' !!}</div>
  </section>

  <section class="fd-card pc-card" aria-labelledby="rk-sentimen">
    <div class="pc-kepala"><div><h2 id="rk-sentimen">Sentimen postingan</h2><p>Dinilai otomatis dari teks postingan.</p></div></div>
    <div>{!! $bar([['Negatif', $an['sentimen']['negatif'], null], ['Netral', $an['sentimen']['netral'], null], ['Positif', $an['sentimen']['positif'], null]]) !!}</div>
  </section>

  <section class="fd-card pc-card" aria-labelledby="rk-tren">
    <div class="pc-kepala"><div><h2 id="rk-tren">Konten diambil per hari</h2><p>Jumlah postingan per tanggal pengambilan (WIB).</p></div></div>
    <div>{!! $bar(collect($an['tren_7_hari'])->when(count($an['tren_7_hari']) > 7, fn ($c) => $c->filter())->map(fn ($n, $tanggal) => [\Illuminate\Support\Carbon::parse($tanggal)->locale('id')->isoFormat('dddd, D MMM'), $n, null])->values()->all()) !!}</div>
  </section>

  <section class="fd-card pc-card" aria-labelledby="rk-kategori">
    <div class="pc-kepala"><div><h2 id="rk-kategori">Kategori terbanyak</h2><p>Lima kategori dengan postingan terbanyak.</p></div><a class="fd-btn-outline" href="/topik?{{ http_build_query(['dari' => $rk['dari'], 'sampai' => $rk['sampai']]) }}">Buka topik</a></div>
    <div>{!! $bar(collect($an['topik_utama'])->map(fn ($n, $kode) => [\App\Support\Kategori::label((string) $kode), $n, null])->values()->all()) ?: '<p class="pc-kosong">Belum ada postingan berkategori.</p>' !!}</div>
  </section>
</div>
</dialog>
@endif

@push('skrip')
@if ($kuota)<script src="/assets/js/kredit-segar.js?v={{ filemtime(public_path('assets/js/kredit-segar.js')) }}" defer></script>@endif
<script src="/assets/vendor/leaflet/leaflet.js"></script>
<script>
  // Pilihan periode di kepala: tutup saat klik di luar, tekan Escape, atau begitu satu periode dipilih (isi lalu ditukar tanpa muat ulang).
  // Elemennya dicari saat kejadian, karena ganti-isi.js menukarnya dengan yang baru tiap periode berganti.
  (function () {
    var periode = function () { return document.querySelector('[data-rk-periode]'); };
    // Sesudah memilih, fokus pindah ke tombol periode; ganti-isi.js meneruskannya ke tombol yang baru.
    var pilih = function (d) { d.open = false; d.querySelector('summary').focus({ preventScroll: true }); };
    document.addEventListener('click', function (e) {
      var d = periode();
      if (!d || !d.open) { return; }
      if (!d.contains(e.target)) { d.open = false; } else if (e.target.closest('.rk-periode-menu a') && !(e.button || e.ctrlKey || e.metaKey || e.shiftKey)) { pilih(d); }
    });
    document.addEventListener('submit', function (e) { var d = periode(); if (d && d.contains(e.target)) { pilih(d); } });
    document.addEventListener('keydown', function (e) { var d = periode(); if (e.key === 'Escape' && d && d.open) { d.open = false; d.querySelector('summary').focus(); } });
  })();
  // Semua pemasangan di bawah menempel ke elemen di dalam isi halaman, jadi diulang tiap isi ditukar (sas:isi-baru dari ganti-isi.js).
  var petaRk, amatPetaRk;
  function pasangRingkasan() {
  // Satu dialog, isinya mengikuti tombol (4 Des 2026): tombol bertujuan hanya menampilkan bagiannya dengan judul kartunya;
  // "Rincian data" menampilkan bagian lain yang tidak punya tombol sendiri.
  (function () {
    var dialog = document.getElementById('rk-rinci');
    if (!dialog) { return; }
    var tombolSemua = document.querySelectorAll('[data-rk-rinci]');
    var punyaTombol = Array.prototype.map.call(tombolSemua, function (t) { return t.dataset.rkRinci; }).filter(Boolean);
    var judul = dialog.querySelector('[data-rk-judul]');
    tombolSemua.forEach(function (tombol) {
      tombol.addEventListener('click', function () {
        var id = tombol.dataset.rkRinci;
        var tujuan = id && document.getElementById(id);
        dialog.querySelectorAll(':scope > section, :scope > .pc-dua').forEach(function (b) {
          b.hidden = tujuan ? b !== tujuan : punyaTombol.indexOf(b.id) >= 0;
        });
        var kartu = tombol.closest('.rk-kepala');
        judul.textContent = tujuan ? (tombol.getAttribute('aria-label') || ((kartu && kartu.querySelector('h2') || {}).textContent || '').trim() || 'Rincian data') : 'Rincian data';
        if (!dialog.open) { dialog.showModal(); }
        dialog.scrollTop = 0;
      });
    });
  })();
  // "Lihat rincian data lainnya": bagian sentimen tetap, bagian lain terbuka di bawahnya; dibuka lagi dari kartu, kembali tertutup.
  (function () {
    var dialog = document.getElementById('rk-rinci'), tombol = dialog && dialog.querySelector('[data-rk-lainnya]');
    if (!tombol) { return; }
    var teks = tombol.querySelector('[data-rk-lainnya-teks]');
    var lain = function () {
      var punya = Array.prototype.map.call(document.querySelectorAll('[data-rk-rinci]'), function (t) { return t.dataset.rkRinci; });
      return Array.prototype.filter.call(dialog.querySelectorAll(':scope > section, :scope > .pc-dua'), function (b) { return b.id !== 'rk-sentimen-rinci' && punya.indexOf(b.id) < 0; });
    };
    var atur = function (buka) {
      tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
      teks.textContent = buka ? 'Sembunyikan rincian data lainnya' : 'Lihat rincian data lainnya';
      lain().forEach(function (b) { b.hidden = !buka; });
      return buka;
    };
    tombol.addEventListener('click', function () {
      var bagian = lain();
      if (atur(tombol.getAttribute('aria-expanded') !== 'true') && bagian[0]) {
        bagian[0].scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
      }
    });
    // Tombol kartu lain mengatur hidden sendiri; di sini hanya mengembalikan tombol ke keadaan tertutup.
    document.querySelectorAll('[data-rk-rinci]').forEach(function (t) { t.addEventListener('click', function () { tombol.setAttribute('aria-expanded', 'false'); teks.textContent = 'Lihat rincian data lainnya'; }); });
  })();
  // Klik topik atau kasus di daftar 10 topik teramai, atau topik penyumbang di Sentimen: ringkasannya tampil di bagian itu dulu, daftar disembunyikan.
  // Di Sentimen hanya tautan topik (data-rk-ringkas); tautan postingan di sana tetap biasa.
  // Tautannya sendiri tetap ke /alarm?id, jadi Ctrl/Cmd-klik (dan tanpa JavaScript) tetap membuka halamannya.
  [['rk-top-rinci', 'a[href^="/alarm?id="]'], ['rk-sentimen-rinci', 'a[data-rk-ringkas]']].forEach(function (pasang) {
    var dialog = document.getElementById('rk-rinci'), bagian = document.getElementById(pasang[0]);
    var rinci = bagian && bagian.querySelector('[data-rk-kasus]');
    if (!rinci || rinci.dataset.terpasang) { return; }
    rinci.dataset.terpasang = '1';
    var isi = rinci.querySelector('[data-rk-kasus-isi]'), lanjut = rinci.querySelector('[data-rk-kasus-lanjut]'), kembali = rinci.querySelector('[data-rk-kasus-kembali]');
    // urutan: jawaban dari klik yang sudah ditinggalkan (kembali, lalu klik kasus lain) dibuang.
    var asal = null, posisi = 0, urutan = 0;
    var tampil = function (buka) { Array.prototype.forEach.call(bagian.children, function (b) { b.hidden = b === rinci ? !buka : buka; }); };
    var keDaftar = function () { urutan++; tampil(false); };
    kembali.addEventListener('click', function () {
      keDaftar();
      dialog.scrollTop = posisi;
      if (asal) { asal.focus({ preventScroll: true }); }
    });
    bagian.addEventListener('click', function (e) {
      var a = e.target.closest(pasang[1]);
      if (!a || rinci.contains(a) || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
      e.preventDefault();
      var nomor = ++urutan;
      asal = a;
      posisi = dialog.scrollTop;
      lanjut.href = a.getAttribute('href');
      isi.textContent = 'Memuat ringkasan…';
      tampil(true);
      dialog.scrollTop = 0;
      kembali.focus({ preventScroll: true });
      // Sesi habis dijawab dengan pengalihan ke halaman masuk: jangan ditempel ke dialog.
      // Topik besar dan kasus: semua postingannya pada periode halaman (data-rk-ringkas); alert tunggal: ringkasan alert itu.
      fetch(a.dataset.rkRingkas || '/ringkasan/kasus/' + encodeURIComponent(new URLSearchParams(a.search).get('id')), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { if (!r.ok || r.redirected) { throw new Error(r.status); } return r.text(); })
        .then(function (html) { if (nomor === urutan) { isi.innerHTML = html; } })
        .catch(function () { if (nomor === urutan) { isi.textContent = 'Ringkasan tidak bisa dimuat. Tekan Lanjut penanganan untuk membuka datanya.'; } });
    });
    // Dialog ditutup: saat dibuka lagi dari kartu, yang tampil daftarnya.
    dialog.addEventListener('close', keDaftar);
  });
  // Donat sentimen (isinya dipasang ulang lewat fetch, maka delegasi di wadahnya): disorot, tengah donat berganti sentimen itu; lepas, kembali ke negatif.
  (function () {
    var isi = document.querySelector('[data-rk-sentimen-isi]');
    if (!isi) { return; }
    function sorot(el, nyala) {
      var t = el && el.closest('.rk-sen-irisan, .rk-sen-leg li'), tengah = isi.querySelector('[data-sen-tengah]');
      if (!tengah) { return; }
      var k = t ? t.dataset.k : 'negatif', sumber = isi.querySelector('.rk-sen-irisan[data-k="' + k + '"], .rk-sen-leg li[data-k="' + k + '"]');
      if (!sumber) { return; }
      tengah.querySelector('b').textContent = sumber.dataset.jumlah; tengah.querySelector('span').textContent = sumber.dataset.label; tengah.querySelector('small').textContent = sumber.dataset.rinci;
      isi.querySelectorAll('.is-sorot').forEach(function (x) { x.classList.remove('is-sorot'); });
      if (t && nyala) { isi.querySelectorAll('[data-k="' + k + '"]').forEach(function (x) { x.classList.add('is-sorot'); }); }
    }
    ['mouseover', 'focusin', 'click'].forEach(function (n) { isi.addEventListener(n, function (e) { sorot(e.target, true); }); });
    ['mouseout', 'focusout'].forEach(function (n) { isi.addEventListener(n, function (e) { if (e.target.closest('.rk-sen-irisan, .rk-sen-leg li')) { sorot(null, false); } }); });
    // Klik baris atau irisan: postingan sentimen itu dimuat di bawah donat dari /ringkasan/sentimen/{kode}; klik lagi menutupnya.
    // Dijaga supaya tidak terpasang dua kali bila wadah ini tidak ikut ditukar: klik ganda akan langsung menutup lagi.
    if (isi.dataset.terpasang) { return; }
    isi.dataset.terpasang = '1';
    var urutan = 0, urutanLv = 0, diam = false;
    var nomorPf = 0;
    isi.addEventListener('click', function (e) {
      var pil = e.target.closest('[data-sen-pf]');
      if (pil) {
        e.preventDefault();
        var nomorIni = ++nomorPf, grup = pil.parentNode, lama = grup.querySelector('.is-aktif');
        function tandai(el) { grup.querySelectorAll('[data-sen-pf]').forEach(function (x) { x.classList.toggle('is-aktif', x === el); if (x === el) { x.setAttribute('aria-current', 'true'); } else { x.removeAttribute('aria-current'); } }); }
        tandai(pil);
        var terbuka = Array.prototype.map.call(isi.querySelectorAll('details[data-lipat][open]'), function (d) { return d.dataset.lipat; });
        // Daftar yang sedang terbuka (postingan di bawah donat, baris level) dibuka lagi setelah isi diganti.
        var wd = isi.querySelector('[data-sen-daftar]'), kBuka = wd && !wd.hidden ? wd.dataset.k : null;
        var lvBuka = isi.querySelector('.rk-bars-buka.is-buka'), lvKode = lvBuka ? lvBuka.dataset.level : null;
        fetch(pil.getAttribute('href'), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { if (!r.ok || r.redirected) { throw new Error(r.status); } return r.text(); })
          .then(function (html) {
            if (nomorIni !== nomorPf) { return; }
            isi.innerHTML = html;
            terbuka.forEach(function (k) { var d = isi.querySelector('details[data-lipat="' + k + '"]'); if (d) { d.open = true; } });
            // Klik programatik: tanpa gulir. Baris yang kosong di filter baru tidak ditemukan, dilewati.
            diam = true;
            var b1 = kBuka && isi.querySelector('.rk-sen-leg li[data-k="' + kBuka + '"][data-url] button'); if (b1) { b1.click(); }
            var b2 = lvKode && isi.querySelector('.rk-bars-buka[data-level="' + lvKode + '"] button'); if (b2) { b2.click(); }
            diam = false;
          })
          .catch(function () {
            if (nomorIni !== nomorPf) { return; }
            tandai(lama);
            var cat = grup.parentNode.querySelector('.rk-sen-pf-galat') || document.createElement('p');
            cat.className = 'pc-catatan rk-sen-pf-galat'; cat.textContent = 'Filter tidak bisa dimuat. Coba lagi.';
            grup.after(cat);
          });
        return;
      }
      var brs = e.target.closest('.rk-bars-buka'), lv = brs && brs.querySelector('button');
      if (lv) {
        var pnl = isi.querySelector('[data-level-daftar="' + brs.dataset.level + '"]'), tutupLv = !pnl.hidden, nomorLv = ++urutanLv, gulirLv = !diam;
        isi.querySelectorAll('.rk-bars-buka').forEach(function (b) { b.classList.remove('is-buka'); b.querySelector('button').setAttribute('aria-expanded', 'false'); });
        isi.querySelectorAll('[data-level-daftar]').forEach(function (p) { p.hidden = true; });
        if (tutupLv) { return; }
        brs.classList.add('is-buka'); lv.setAttribute('aria-expanded', 'true');
        pnl.hidden = false; pnl.textContent = 'Memuat postingan…';
        fetch(brs.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { if (!r.ok || r.redirected) { throw new Error(r.status); } return r.text(); })
          .then(function (html) { if (nomorLv === urutanLv) { pnl.innerHTML = html; if (gulirLv) { pnl.scrollIntoView({ block: 'nearest' }); } } })
          .catch(function () { if (nomorLv === urutanLv) { pnl.textContent = 'Postingan tidak bisa dimuat. Coba klik lagi.'; } });
        return;
      }
      var t = e.target.closest('.rk-sen-irisan, .rk-sen-leg li'), wadah = isi.querySelector('[data-sen-daftar]');
      var baris = t && isi.querySelector('.rk-sen-leg li[data-k="' + t.dataset.k + '"][data-url]');
      if (!baris || !wadah) { return; }
      // urutan: jawaban dari klik yang sudah ditinggalkan dibuang.
      var tutup = !wadah.hidden && wadah.dataset.k === baris.dataset.k, nomor = ++urutan, gulir = !diam;
      isi.querySelectorAll('.rk-sen-leg li[data-url]').forEach(function (li) {
        var buka = !tutup && li === baris;
        li.classList.toggle('is-buka', buka);
        li.querySelector('button').setAttribute('aria-expanded', buka ? 'true' : 'false');
      });
      wadah.hidden = tutup;
      if (tutup) { return; }
      wadah.dataset.k = baris.dataset.k;
      wadah.textContent = 'Memuat postingan…';
      // Sesi habis dijawab dengan pengalihan ke halaman masuk: jangan ditempel ke dialog.
      fetch(baris.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { if (!r.ok || r.redirected) { throw new Error(r.status); } return r.text(); })
        .then(function (html) { if (nomor === urutan) { wadah.innerHTML = html; if (gulir) { wadah.scrollIntoView({ block: 'nearest' }); } } })
        .catch(function () { if (nomor === urutan) { wadah.textContent = 'Postingan tidak bisa dimuat. Coba klik lagi.'; } });
    });
  })();
  (function () {
    var wadah = document.getElementById('rk-peta');
    if (!wadah) { return; }
    var titik = JSON.parse(wadah.dataset.titik);
    if (petaRk) { petaRk.remove(); amatPetaRk && amatPetaRk.disconnect(); }
    var bolehAlarm = @json($bolehAlarm ?? false);
    // Di ponsel peta tidak ikut digeser jari, supaya gulir halaman tidak tersangkut di peta.
    var peta = petaRk = L.map(wadah, { zoomSnap: 0, scrollWheelZoom: false, dragging: !L.Browser.mobile, zoomControl: !L.Browser.mobile }).setView([-2.5, 118], 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(peta);
    function aman(teks) {
      return String(teks).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }
    var letak = titik.map(function (p) {
      L.circleMarker([p.lintang, p.bujur], { radius: Math.min(10, 4 + Math.log2(p.jumlah + 1)), weight: 1.5, color: '#fff', fillColor: p.kritis > 0 ? '#DC2626' : (p.genting > 0 ? '#EA580C' : '#132B66'), fillOpacity: 0.9 })
        .addTo(peta)
        .bindPopup('<strong>' + aman(p.nama) + '</strong><br>' + p.jumlah + ' sentimen, ' + p.genting + ' di antaranya Tinggi atau Kritis (' + p.kritis + ' Kritis)' +
          (bolehAlarm ? '<br><a href="/alarm?wilayah=' + encodeURIComponent(p.id) + '&verifikasi=semua' + {!! json_encode('&'.http_build_query($semuaLevel).'&dari='.$rk['dari'].'&sampai='.$rk['sampai']) !!} + '">Lihat sentimennya</a>' : ''));
      return [p.lintang, p.bujur];
    });
    // Kartu berubah ukuran setelah tata letak selesai, atau peta ditampilkan lagi lewat tombol pilih: peta dipaskan ulang
    // supaya titik selalu memenuhi bingkai. Saat peta sedang disembunyikan tidak ada yang perlu dipaskan.
    // Tanpa animasi: peta bisa dibuang (periode diganti) saat animasi masih jalan, dan Leaflet lalu galat di langkah animasi berikutnya.
    // Akun Polda: bingkai mengikuti wilayah Poldanya, ada titik atau tidak; selain itu mengikuti titik.
    var bingkai = JSON.parse(wadah.dataset.bingkai);
    function paskan() { if (wadah.offsetWidth === 0) { return; } peta.invalidateSize(); if (bingkai) { peta.fitBounds(bingkai, { animate: false }); } else if (letak.length > 0) { peta.fitBounds(letak, { padding: [12, 12], maxZoom: 9, animate: false }); } }
    paskan();
    if (window.ResizeObserver) { amatPetaRk = new ResizeObserver(paskan); amatPetaRk.observe(wadah); }
  })();
  }
  pasangRingkasan();
  document.addEventListener('sas:isi-baru', pasangRingkasan);
</script>
@endpush
@endsection
