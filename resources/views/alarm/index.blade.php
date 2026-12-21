@extends('layouts.app')
@section('galat-lokal', '1')
@section('cara-baca-atas', '1') {{-- tombol pembukanya sudah di bilah atas (_pil) --}}
@section('gaya-c', '1')

@section('judul', 'Data Sentimen')

@push('kepala')
<link rel="stylesheet" href="/assets/css/p-ews.css?v={{ filemtime(public_path('assets/css/p-ews.css')) }}">
<link rel="stylesheet" href="/assets/css/u-umum.css?v={{ filemtime(public_path('assets/css/u-umum.css')) }}">
@endpush
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/antrean.css?v={{ filemtime(public_path('assets/css/antrean.css')) }}">
@endpush

@section('aksi-kepala')
@include('partials.periode-daftar', ['aksi' => '/alarm', 'rk' => \App\Support\PeriodeDaftar::untuk('/alarm', request()->query(), $filter['rentang'], $filter['dari'] ?? $filter['tanggal'], $filter['sampai'] ?? $filter['tanggal'])])
@endsection

@section('isi')
@php
  $tautan = fn (array $tambahan) => '/alarm?'.http_build_query(array_filter(
    array_merge($filter, $tambahan),
    fn ($nilai) => $nilai !== null && $nilai !== ''
  ));
  $sudahBertiket = $tiketTerkait->isNotEmpty();
  $warnaLevel = ['kritis' => 'var(--red-700)', 'tinggi' => 'var(--accent-orange)', 'sedang' => 'var(--amber-700)', 'rendah' => 'var(--green-700)'];
  $kelasVerifikasi = ['menunggu' => 'check', 'dikirim' => 'sent'][$terpilih?->status_verifikasi->value] ?? null;
  $maksKonten = max(1, ...array_values($platformKonten->all() ?: [0]));
  $kunciDialog = ['satuan_tujuan_id', 'tingkat_urgensi', 'ringkasan', 'capture'];
  $hal = $halaman;
  $labelUrut = ['level' => 'Level tertinggi', 'terbaru' => 'Terbaru', 'skor' => 'Skor tertinggi', 'interaksi' => 'Interaksi tertinggi', 'tayangan' => 'Tayangan tertinggi', 'terlama' => 'Terlama'];
  $urutAktif = $filter['urut'] ?? 'level';
  $levelDipilih = $filter['level'] ? explode(',', $filter['level']) : [];
  $totalAntrean = $halamanDaftar->total();
  $teksTanggal = null;
  if ($filter['dari']) {
    $d1 = \Illuminate\Support\Carbon::parse($filter['dari'])->locale('id'); $d2 = \Illuminate\Support\Carbon::parse($filter['sampai'])->locale('id');
    $teksTanggal = $filter['dari'] === $filter['sampai'] ? $d1->translatedFormat('j M Y') : $d1->translatedFormat('j M').' – '.$d2->translatedFormat('j M Y');
  }
  // Kartu memakai platform sumber yang cocok dengan filter platform, bukan sekadar yang engagement-nya tertinggi.
  $kodeSaring = $filter['platform'] ? array_merge([], ...array_map(\App\Enums\Platform::kelompok(...), explode(',', $filter['platform']))) : [];
  $chip = [];
  if ($filter['q']) { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$filter['q'].'”', 'hapus' => $tautan(['q' => null])]; }
  foreach ($levelDipilih as $l) { $chip[] = ['label' => 'Level', 'nilai' => ucfirst($l), 'hapus' => $tautan(['level' => implode(',', array_diff($levelDipilih, [$l])) ?: null])]; }
  // Tanpa tab sendiri (daftarnya nyaris sama dengan Menunggu verifikasi); dibuka dari tautan "siap dibuatkan respon".
  if ($filter['siap_tiket']) { $chip[] = ['label' => 'Verifikasi', 'nilai' => 'Siap dibuatkan tiket', 'hapus' => $tautan(['siap_tiket' => null, 'verifikasi' => 'menunggu'])]; }
  if ($filter['polda'] && request()->filled('polda')) { $chip[] = ['label' => 'Polda', 'nilai' => $wilayahFilter['poldaPilihan']->firstWhere('id', $filter['polda'])?->nama ?? '#'.$filter['polda'], 'hapus' => $tautan(['polda' => null])]; }
  if ($filter['platform']) { $chip[] = ['label' => 'Platform', 'nilai' => implode(', ', array_map(fn ($p) => \App\Enums\Platform::label($p), explode(',', $filter['platform']))), 'hapus' => $tautan(['platform' => null])]; }
  if ($filter['rentang']) { $chip[] = ['label' => 'Rentang', 'nilai' => \App\Support\Rentang::label($filter['rentang']), 'hapus' => $tautan(['rentang' => null])]; }
  if ($filter['tanpa_wilayah']) { $chip[] = ['label' => 'Wilayah', 'nilai' => 'Semua wilayah', 'hapus' => $tautan(['tanpa_wilayah' => null])]; }
  if ($filter['mention']) { $chip[] = ['label' => 'Sumber', 'nilai' => 'Mention akun resmi', 'hapus' => $tautan(['mention' => null])]; }
  if ($filter['viral']) { $chip[] = ['label' => 'Viral', 'nilai' => $filter['viral'] === 'potensi' ? 'Potensi viral' : 'Sudah viral', 'hapus' => $tautan(['viral' => null])]; }
  if ($filter['tanggal']) { $chip[] = ['label' => 'Tanggal', 'nilai' => \Illuminate\Support\Carbon::parse($filter['tanggal'])->translatedFormat('d M Y'), 'hapus' => $tautan(['tanggal' => null])]; }
  if ($filter['dari']) { $chip[] = ['label' => 'Tanggal', 'nilai' => $teksTanggal, 'hapus' => $tautan(['dari' => null, 'sampai' => null])]; }
  if ($filter['topik']) { $chip[] = ['label' => 'Topik', 'nilai' => \App\Support\Kategori::label($filter['topik']), 'hapus' => $tautan(['topik' => null])]; }
  if ($urutAktif !== 'level') { $chip[] = ['label' => 'Urutan', 'nilai' => $labelUrut[$urutAktif], 'hapus' => $tautan(['urut' => null])]; }
  // Filter di dalam panel; cari, level (pil), urutan, dan periode (kanan atas) punya kontrol sendiri.
  $jumlahFilter = count(array_filter($chip, fn ($c) => ! in_array($c['label'], ['Cari', 'Level', 'Platform', 'Urutan', 'Verifikasi', 'Rentang', 'Tanggal'], true)));
  // Kartu terpilih menunjuk langkah berikutnya di panel kanan; kartu lain membuka alertnya.
  // Aturan klien 7 Des 2026: positif dan netral cukup diketahui, tanpa level dan tanpa respon.
  $statusTerpilih = $terpilih?->statusSentimen() ?? 'negatif';
  $negatifTerpilih = $statusTerpilih === 'negatif';
  // Belum dinilai Autonomus bukan netral: tidak ditulis "Cukup diketahui" (18 Des 2026).
  $labelBukanNegatif = $statusTerpilih === 'belum_dinilai' ? 'Belum dinilai' : 'Cukup diketahui';
  $aksiTerpilih = (! \App\Support\Menu::bisaBertindakAlert() || ! $negatifTerpilih ? 'Rincian' : ($sudahBertiket ? 'Lihat tiket' : ($commandCenter ? 'Buat tiket' : 'Verifikasi'))).' →';
@endphp

{{-- Status jadi grup pil pertama di bilah alat (alarm._pil), sama seperti Status di Tiket. --}}
@php
  $statusAktif = $filter['siap_tiket'] ? 'siap_tiket' : $filter['verifikasi'];
  $tabStatus = ['semua' => 'Semua', 'menunggu' => 'Menunggu verifikasi', 'dikirim' => 'Terkirim', 'tidak_relevan' => 'Diabaikan'];
@endphp
@include('partials.bilah-alat', [
  'aksi' => '/alarm', 'q' => $filter['q'], 'placeholder' => 'Cari sentimen, akun, wilayah, atau nomor AL…', 'jumlahFilter' => $jumlahFilter,
  'urut' => $urutAktif, 'opsiUrut' => $labelUrut, 'tersembunyi' => ['rentang' => $filter['rentang'], 'level' => $filter['level'], 'platform' => $filter['platform'], 'tanpa_wilayah' => $filter['tanpa_wilayah'], 'tanggal' => $filter['tanggal'], 'dari' => $filter['dari'], 'sampai' => $filter['sampai'], 'topik' => $filter['topik'], 'verifikasi' => $verifikasiBawaan ? null : $filter['verifikasi'], 'siap_tiket' => $filter['siap_tiket']],
  'filterView' => 'alarm._filter', 'pilView' => 'alarm._pil',
  // Semua filter yang dihitung lencana Filter ($jumlahFilter) ikut dikosongkan.
  'aturUlang' => $tautan(['polda' => null, 'wilayah' => null, 'rentang' => null, 'tanpa_wilayah' => null, 'mention' => null, 'viral' => null, 'tanggal' => null, 'dari' => null, 'sampai' => null, 'topik' => null]),
])

@include('partials.baris-hasil', [
  'jumlah' => $totalAntrean, 'satuan' => 'sentimen',
  'keterangan' => ($filter['verifikasi'] === 'menunggu' && ! $filter['siap_tiket'] ? 'menunggu verifikasi · ' : '').($teksTanggal ?? \App\Support\Rentang::keterangan($filter['rentang'])),
  // Level dan platform sudah terlihat di pil yang aktif; cip hanya untuk filter tanpa kontrol yang terlihat.
  'chip' => array_values(array_filter($chip, fn ($c) => ! in_array($c['label'], ['Level', 'Platform'], true))), 'hapusSemua' => '/alarm',
])
@if ($terlambatTiketJumlah > 0)
  <p class="page-hint" role="note">{{ number_format($terlambatTiketJumlah, 0, ',', '.') }} peringatan dini sudah melewati batas {{ app(\App\Services\Konfigurasi\ParameterService::class)->nilai('tiket_batas_menit') }} menit tanpa tiket.@if ($filter['siap_tiket']) Ditaruh paling atas daftar.@else <a class="fd-link" href="/alarm?siap_tiket=1">Buatkan tiket →</a>@endif</p>
@endif
{{-- Catatan terlambat di atas sudah menaut ke daftar yang sama; cukup satu baris. --}}
@if ($siapTiketJumlah > 0 && $daftar->isNotEmpty() && $terlambatTiketJumlah === 0)
  <p class="page-hint" role="note">{{ number_format($siapTiketJumlah, 0, ',', '.') }} sentimen lain <a class="fd-link" href="/alarm?siap_tiket=1">siap dibuatkan tiket →</a></p>
@endif
@unless (\App\Support\Menu::bisaBertindakAlert())
  <p class="ant-catatan" role="note">Hanya lihat. Verifikasi dan tiket dikerjakan Operator Pemantau dan Mabes.</p>
@endunless
@include('alarm._petunjuk-skor')

<div class="ant-grid{{ $terpilih ? '' : ' is-tunggal' }}">
  <section class="ant-daftar" data-feed aria-label="Daftar sentimen">
    <div class="ant-kartu-list">
      @forelse ($daftar as $item)
        @php
          $negatifItem = $item->negatif();
          $levelItem = $item->level->value;
          $namaWilayahItem = $wilayahPilihan->firstWhere('id', $item->satuan_wilayah_id)?->nama;
          $dipilih = $item->id === $terpilih->id;
          // Judul kartu dari postingan itu sendiri (QC 15 Des): judul topik membuat kartu sekejadian terlihat kembar; topik jadi pil di bawah.
          $judulKartu = app(\App\Services\Ringkasan\RingkasanIsu::class)->judul($item->sumberLevel, $item->ringkasan);
        @endphp
        <article class="fd-card fd-topik ant-kartu ant-alert lvl-{{ $levelItem }}{{ $dipilih ? ' is-dipilih' : '' }}" aria-labelledby="al-{{ $item->id }}" @if ($dipilih) aria-current="true" @endif>
          <div class="fd-bar" aria-hidden="true"></div>
          <div class="fd-topik-isi">
            <div class="fd-judul-row">
              <h2 id="al-{{ $item->id }}">@if ($dipilih){{ $judulKartu }}@else<a class="fd-tautan-kartu" href="{{ $tautan(['id' => $item->id, 'halaman' => $hal > 1 ? $hal : null]) }}#ews-detail">{{ $judulKartu }}</a>@endif</h2>
              <span class="fd-lvl">{{ $negatifItem ? mb_strtoupper($item->level->label()) : ($item->statusSentimen() === 'belum_dinilai' ? 'BELUM DINILAI' : 'CUKUP DIKETAHUI') }}</span>
            </div>
            @php
              $sumberUrut = $item->sumberLevel->sortByDesc('engagement');
              $platformItem = ($kodeSaring ? $sumberUrut->first(fn ($s) => in_array($s->platform->value ?? $s->platform, $kodeSaring, true)) : null)?->platform ?? $sumberUrut->first()?->platform;
              $statusItem = $item->status_verifikasi;
            @endphp
            {{-- Kartu hanya judul, konteks, dan alasan level; ringkasan, nomor AL, dan skor ada di panel kanan. Seluruh kartu adalah tautan (judulnya). --}}
            <p class="ant-konteks">{{ $namaWilayahItem ?? 'Semua wilayah' }}@if ($platformItem) · {{ \App\Enums\Platform::label((string) ($platformItem->value ?? $platformItem)) }}@endif · {{ $item->created_at?->locale('id')->diffForHumans() ?? 'waktu belum tercatat' }}@if ($item->mention_count > 1) · {{ number_format($item->mention_count, 0, ',', '.') }} postingan @endif</p>
            @if ($item->kejadian?->judul)<p class="fd-why"><a class="ant-topik-pil" href="/topik?{{ http_build_query(['q' => \Illuminate\Support\Str::limit($item->kejadian->judul, 120, '')]) }}" title="Buka di Topik">Topik: {{ \Illuminate\Support\Str::limit($item->kejadian->judul, 60) }} · {{ number_format((int) ($jumlahTopik[$item->kejadian_id] ?? 1), 0, ',', '.') }} postingan</a></p>@endif
            @if ($item->perluDitinjau())<p class="fd-why"><span class="fd-chip-alasan">Perlu ditinjau</span></p>@endif
            @if (! empty($tagSatuan[$item->id]))<p class="fd-why"><span class="fd-chip-alasan">Men-tag {{ implode(', ', array_slice($tagSatuan[$item->id], 0, 2)) }}@if (count($tagSatuan[$item->id]) > 2) +{{ count($tagSatuan[$item->id]) - 2 }}@endif</span></p>@endif
            @if ($statusItem !== \App\Enums\StatusVerifikasi::Menunggu || ($turun = $item->turunDari()))
              <p class="fd-why">@if ($statusItem !== \App\Enums\StatusVerifikasi::Menunggu)<span class="fd-chip-alasan ant-status-{{ $statusItem->value }}">{{ $statusItem->label() }}</span>@endif @if (in_array($item->id, $terlambatTiketId, true))<span class="fd-chip-alasan">Lewat batas tiket</span>@endif @if ($turun = $item->turunDari())<span class="fd-muted">Turun dari {{ $turun->label() }}</span>@endif</p>
            @endif
            @if ($dipilih)
            <div class="fd-aksi">
              <span class="fd-aksi-teks">{{ $item->alasanSingkat() }}</span>
              <span class="fd-aksi-tombol"><a class="fd-btn fd-btn-primary fd-tautan-kartu" aria-describedby="al-{{ $item->id }}" href="#ews-next-action">{{ $aksiTerpilih }}</a></span>
            </div>
            @else
            <p class="ant-konteks">{{ $item->alasanSingkat() }}</p>
            @endif
          </div>
        </article>
      @empty
        <div class="fd-card fd-kosong" role="status">
          @if ($filter['siap_tiket'])
            <h2>Belum ada sentimen siap dibuatkan tiket</h2>
            <p>Semuanya sudah punya tiket atau ditandai tidak relevan.</p>
            <a class="fd-btn fd-btn-primary" href="/alarm">Hapus semua filter</a>
          @elseif ($chip)
            <h2>Tidak ada sentimen yang cocok dengan filter ini</h2>
            <p>Kurangi filter untuk melihat sentimen lain.</p>
            <a class="fd-btn fd-btn-primary" href="/alarm">Hapus semua filter</a>
          @elseif ($siapTiketJumlah > 0)
            <h2>Tidak ada sentimen menunggu verifikasi</h2>
            <p>{{ number_format($siapTiketJumlah, 0, ',', '.') }} sentimen sudah dikirim sebagai peringatan dini dan belum punya tiket.</p>
            <a class="fd-btn fd-btn-primary" href="/alarm?siap_tiket=1">Lihat yang siap dibuatkan tiket</a>
          @elseif ($filter['verifikasi'] !== 'semua' && ($jumlahStatus['semua'] ?? 0) > 0)
            <h2>{{ ['menunggu' => 'Tidak ada sentimen menunggu verifikasi', 'dikirim' => 'Belum ada peringatan dini terkirim', 'tidak_relevan' => 'Belum ada sentimen yang diabaikan'][$filter['verifikasi']] ?? 'Tidak ada sentimen dengan status ini' }}</h2>
            <p>Sentimen dengan status lain ada di status Semua.</p>
            <a class="fd-btn fd-btn-outline" href="{{ $tautan(['verifikasi' => 'semua', 'siap_tiket' => null]) }}">Lihat semua status</a>
          @else
            <h2>Wilayah Anda belum punya sentimen</h2>
            <p>Sentimen muncul saat pemantauan menemukan banyak postingan baru untuk kata kunci di wilayah Anda.</p>
            @if (auth()->user()->punyaHak(\App\Enums\Hak::AdminKonfigurasi))<a class="fd-btn fd-btn-primary" href="/admin/konfigurasi">Atur kata kunci pantauan</a>@else<p>Kata kunci diatur admin.</p>@endif
          @endif
        </div>
      @endforelse
    </div>
    @if ($daftar->isNotEmpty())
      {{-- Tautan memuat id supaya urutan kartu di respons sama dengan halaman ini saat alert terpilih disisipkan di depan. --}}
      <div class="fd-foot">
        <span>Menampilkan {{ number_format($daftar->count(), 0, ',', '.') }} dari {{ number_format($halamanDaftar->total(), 0, ',', '.') }} sentimen</span>
        @if ($halamanDaftar->hasMorePages())<a class="fd-link" href="{{ $tautan(['halaman' => $hal + 1, 'id' => request()->integer('id') ?: null]) }}" data-muat-lagi>Muat lebih banyak</a>@endif
      </div>
    @endif
  </section>

      @if ($terpilih)
      <section class="ews-detail fd-card" id="ews-detail" aria-labelledby="ews-detail-title">
        @php
          $menunggu = $terpilih->status_verifikasi->value === 'menunggu';
          $bisaTolak = $operator && $menunggu && ! $sudahBertiket;
          $bisaPeringatan = $negatifTerpilih && $operator && $menunggu && ! $sudahBertiket && ! $bisaKirimLangsung;
          $bisaNilaiSekarang = $statusTerpilih === 'belum_dinilai' && ! $sudahBertiket && $terpilih->status_verifikasi->value !== 'tidak_relevan' && auth()->user()->punyaHak(\App\Enums\Hak::IsuNilaiSekarang) && $terpilih->postinganUntukNilaiSekarang()->exists();
          $bisaKoreksi = ! $negatifTerpilih && ! $sudahBertiket && $terpilih->status_verifikasi->value !== 'tidak_relevan' && auth()->user()->punyaHak(\App\Enums\Hak::IsuKoreksiSentimen)
            && ($statusTerpilih === 'belum_dinilai' || $terpilih->perluDitinjau());
          $koreksiTerakhir = $negatifTerpilih ? \App\Models\KoreksiSentimen::query()->where('isu_id', $terpilih->id)->with('oleh:id,nama')->latest('id')->first() : null;
          $bisaTiketBaru = $negatifTerpilih && ($bisaBuatTiket || $bisaKirimLangsung) && ! $sudahBertiket;
        @endphp
        {{-- Tata letak 4 Des 2026: aksi di kanan atas judul (masing-masing membuka pop-up), lalu postingan, fakta, angka, dan asal skor. --}}
        <div class="ews-detail-head">
          <div class="ews-id"><span class="ews-pill badge {{ $negatifTerpilih ? $terpilih->level->kelasBadge() : 'badge-neutral' }}">{{ $negatifTerpilih ? $terpilih->level->label() : $labelBukanNegatif }}</span> AL-{{ str_pad((string) $terpilih->id, 6, '0', STR_PAD_LEFT) }}@if ($terpilih->dihitung_pada) · {{ $terpilih->dihitung_pada->copy()->setTimezone(\App\Support\Zona::nama())->translatedFormat('d M Y, H.i').' '.\App\Support\Zona::label() }}@endif</div>
          <h2 id="ews-detail-title">{{ app(\App\Services\Ringkasan\RingkasanIsu::class)->judul($terpilih->sumberLevel, $terpilih->ringkasan) }}</h2>
          <div class="ews-head-aksi" id="ews-next-action">
            @if ($sudahBertiket)
              <a class="ews-tombol primary" href="/tiket/{{ $tiketTerkait->first()->id }}">Buka tiket {{ $tiketTerkait->first()->nomor }} →</a>
            @endif
            @if ($bisaTolak)<button type="button" class="ews-tombol" id="ews-buka-tolak" aria-haspopup="dialog">Tidak relevan</button>@endif
            @if ($bisaNilaiSekarang)
              <form method="post" action="{{ route('isu.nilai-sekarang', $terpilih->id) }}" onsubmit="return confirm('Nilai sentimen ini sekarang dengan Autonomus? Ini memakai kuota Autonomus dan hanya bisa sekali per postingan.')">@csrf<button type="submit" class="ews-tombol primary">Nilai sekarang</button></form>
            @endif
            @if ($bisaKoreksi)<button type="button" class="ews-tombol" id="ews-buka-koreksi" aria-haspopup="dialog">Koreksi ke negatif</button>@endif
            @if ($bisaPeringatan)
              <form method="post" action="/isu/{{ $terpilih->id }}/early-warning" onsubmit="return confirm('Kirim sentimen ini sebagai peringatan dini ke Mabes?')">@csrf<button type="submit" class="ews-tombol primary">Kirim peringatan dini</button></form>
            @endif
            @if ($bisaTiketBaru)<button type="button" class="ews-tombol primary" id="ews-buka-kirim" aria-haspopup="dialog">Buat tiket</button>@endif
          </div>
        </div>

        <p class="ews-status-baris">@if ($terpilih->perluDitinjau())<span class="fd-chip-alasan">Perlu ditinjau</span> @endif<span class="ews-status {{ $kelasVerifikasi ? 'st-'.$kelasVerifikasi : '' }}">{{ $terpilih->status_verifikasi->label() }}</span>
          @if ($sudahBertiket)
            @if ($tiketTerkait->first()->status->value === 'baru') Tiket sentimen ini sudah dibuat. Mabes perlu mengirimkannya ke {{ $tiketTerkait->first()->satuanTujuan->nama }}.@else Tiket sentimen ini sudah dikirim ke {{ $tiketTerkait->first()->satuanTujuan->nama }}.@endif Satu sentimen hanya punya satu tiket.
          @elseif ($menunggu && ! $negatifTerpilih)
            {{-- Belum negatif: tidak ada langkah tiket yang bisa disebut; catatan di bawah menjelaskan statusnya. --}}
          @elseif ($menunggu)
            @if ($bisaPeringatan) Kirim peringatan dini agar Mabes dapat membuat tiket.@elseif (! $bisaKirimLangsung && ! $bisaBuatTiket) Menunggu Mabes mengirim tiket.@else Saat tiket dibuat, verifikasi ikut tercatat.@endif
          @elseif ($terpilih->status_verifikasi->value === 'dikirim')
            Peringatan dini sudah dikirim. @if ($bisaBuatTiket) {{ $poldaSendiri ? 'Kirim tiket ke Polda sendiri atau Polres di bawahnya untuk tindak lanjut.' : 'Mabes: kirim tiket ke Polda tujuan untuk tindak lanjut.' }}@else Mabes dapat membuat tiket jika sentimen ini belum memiliki tiket.@endif
          @else
            Sentimen ditandai tidak relevan.@if ($terpilih->alasan_tidak_relevan) Alasan: {{ $terpilih->alasan_tidak_relevan }}@endif
          @endif
        </p>
        @if ($statusTerpilih === 'belum_dinilai' && ! $sudahBertiket)<p class="fd-muted ews-catatan-cukup">Belum dinilai Autonomus. Tiket baru bisa dibuat setelah sentimennya dinilai negatif.</p>@endif
        @if ($statusTerpilih === 'cukup_diketahui' && $commandCenter && ! $sudahBertiket)<p class="fd-muted ews-catatan-cukup">Sentimen positif atau netral: cukup diketahui, tidak perlu tiket.</p>@endif
        @if ($koreksiTerakhir)<p class="fd-muted ews-catatan-cukup">Dikoreksi ke negatif oleh {{ $koreksiTerakhir->oleh?->nama ?? 'pengguna' }}, {{ \App\Support\Zona::waktu($koreksiTerakhir->created_at) }}. Alasan: {{ rtrim(trim($koreksiTerakhir->alasan), '.') }}. Penilaian asli Autonomus tetap tersimpan.</p>@endif
        @if ($errors->has('aksi'))<p class="ews-error" role="alert">{{ $errors->first('aksi') }}</p>@endif

        @if ($bisaTolak)
          <dialog id="ews-dialog-tolak" class="ews-dialog" aria-labelledby="ews-tolak-judul">
            <form method="post" action="/isu/{{ $terpilih->id }}/tidak-relevan" class="ews-send">
              @csrf
              <h3 id="ews-tolak-judul">Kenapa tidak relevan?</h3>
              <p class="ews-send-isu">{{ $terpilih->judul() }}</p>
              @error('alasan')<p class="ews-error" role="alert">{{ $message }}</p>@enderror
              <label for="ewsAlasan">Alasan (wajib)</label>
              <textarea id="ewsAlasan" name="alasan" required maxlength="2000" rows="3" placeholder="Contoh: berita lama, bukan wilayah Indonesia, atau akun parodi">{{ old('alasan') }}</textarea>
              <p class="ews-send-isu">Sentimen keluar dari antrean setelah ditandai.</p>
              <div class="ews-send-aksi">
                <button type="button" id="ews-batal-tolak">Batal</button>
                <button type="submit" class="primary">Tandai tidak relevan</button>
              </div>
            </form>
          </dialog>
          <script>
            (() => {
              const dialog = document.getElementById('ews-dialog-tolak');
              document.getElementById('ews-buka-tolak').addEventListener('click', () => { dialog.showModal(); document.getElementById('ewsAlasan').focus(); });
              document.getElementById('ews-batal-tolak').addEventListener('click', () => dialog.close());
              @if ($errors->has('alasan') && old('formulir') !== 'koreksi') dialog.showModal(); @endif
            })();
          </script>
        @endif
        @if ($bisaKoreksi)
          <dialog id="ews-dialog-koreksi" class="ews-dialog" aria-labelledby="ews-koreksi-judul">
            <form method="post" action="{{ route('isu.koreksi-negatif', $terpilih->id) }}" class="ews-send">
              @csrf
              <input type="hidden" name="formulir" value="koreksi">
              <h3 id="ews-koreksi-judul">Koreksi ke negatif</h3>
              <p class="ews-send-isu">{{ $terpilih->judul() }}</p>
              @if (old('formulir') === 'koreksi')@error('alasan')<p class="ews-error" role="alert">{{ $message }}</p>@enderror @endif
              <label for="ewsAlasanKoreksi">Alasan (wajib)</label>
              <textarea id="ewsAlasanKoreksi" name="alasan" required maxlength="2000" rows="3" placeholder="Contoh: berita penembakan, korban tewas, menyudutkan Polri soal keamanan">{{ old('formulir') === 'koreksi' ? old('alasan') : '' }}</textarea>
              <label for="ewsBeratKoreksi">Seberapa negatif</label>
              <select id="ewsBeratKoreksi" name="berat">
                <option value="ringan">Ringan</option>
                <option value="jelas" selected>Jelas</option>
                <option value="berat">Berat</option>
              </select>
              <p class="ews-send-isu">Level dihitung ulang dan tiket bisa dibuat. Koreksi tercatat atas nama Anda; penilaian asli Autonomus tidak diubah.</p>
              <div class="ews-send-aksi">
                <button type="button" id="ews-batal-koreksi">Batal</button>
                <button type="submit" class="primary">Koreksi ke negatif</button>
              </div>
            </form>
          </dialog>
          <script>
            (() => {
              const dialog = document.getElementById('ews-dialog-koreksi');
              document.getElementById('ews-buka-koreksi').addEventListener('click', () => { dialog.showModal(); document.getElementById('ewsAlasanKoreksi').focus(); });
              document.getElementById('ews-batal-koreksi').addEventListener('click', () => dialog.close());
              @if ($errors->has('alasan') && old('formulir') === 'koreksi') dialog.showModal(); @endif
            })();
          </script>
        @endif
        @if ($bisaTiketBaru)
        <dialog id="ews-dialog-kirim" class="ews-dialog" aria-labelledby="ews-dialog-judul">
          <form method="post" action="{{ route('isu.buat-tiket', $terpilih->id) }}" class="ews-send" enctype="multipart/form-data">
            @csrf
            <h3 id="ews-dialog-judul">{{ $poldaSendiri ? 'Kirim tiket ke mana?' : 'Kirim tiket ke Polda mana?' }}</h3>
            @foreach ($kunciDialog as $kunci)@foreach ($errors->get($kunci) as $pesan)<p class="ews-error" role="alert">{{ $pesan }}</p>@endforeach @endforeach
            <p class="ews-send-isu">{{ $terpilih->judul() }}@if ($intiKirim = $terpilih->inti())<br><small>{{ $intiKirim }}</small>@endif</p>
            @if ($poldaRekomendasi)
              <div class="ews-send-saran"><span>Rekomendasi</span><strong>{{ $poldaRekomendasi->nama }}</strong>
                <small>Wilayah yang disebut di postingan: {{ $namaWilayah }}@if ($namaWilayah !== $poldaRekomendasi->nama), di bawah {{ $poldaRekomendasi->nama }}@endif.</small></div>
            @else
              <div class="ews-send-saran kosong"><span>Belum ada rekomendasi</span><small>Postingan ini tidak menyebut wilayah yang dikenali. Pilih Polda sendiri.</small></div>
            @endif
            <label for="ewsSatuan">{{ $poldaSendiri ? 'Satuan tujuan' : 'Polda tujuan (bisa diganti)' }}</label>
            <select id="ewsSatuan" name="satuan_tujuan_id" data-cari="Cari satuan" required>
              <option value="" disabled @selected(! $poldaRekomendasi && ! $poldaSendiri)>{{ $poldaSendiri ? 'Pilih satuan' : 'Pilih Polda' }}</option>
              @foreach ($poldaPilihan as $polda)<option value="{{ $polda->id }}" @selected($polda->id === (int) old('satuan_tujuan_id', $poldaRekomendasi?->id))>{{ $polda->nama }}{{ ($poldaSendiri && $polda->jenis === 'polda') || $polda->jenis === 'mabes' ? ' (ditangani sendiri)' : '' }}{{ $polda->id === $poldaRekomendasi?->id ? ' (rekomendasi)' : '' }}</option>@endforeach
            </select>
            {{-- Kecepatan penanganan tidak dipilih manual (notulen 1 Des): respon mengikuti level alert. --}}
            <input type="hidden" name="tingkat_urgensi" value="{{ $terpilih->level->value }}">
            <label for="ewsRingkasan">Ringkasan tiket</label>
            {{-- Judul ringkas yang sama dengan kartu alert (judul topik autonomus atau kalimat pertama postingan),
                 bukan ringkasan tersimpan "Platform: isi postingan…" yang panjang dan terpotong. --}}
            <input id="ewsRingkasan" name="ringkasan" maxlength="255" required value="{{ old('ringkasan', \Illuminate\Support\Str::limit($terpilih->judul(), 255, '')) }}">
            <div class="ews-send-aksi">
              <button type="button" id="ews-batal-kirim">Batal</button>
              @if ($bisaBuatTiket)<button type="submit">Simpan draf saja</button>@endif
              <button type="submit" name="kirim" value="1" class="primary" id="ews-tombol-kirim">Kirim tiket</button>
            </div>
          </form>
        </dialog>
        <script>
          (() => {
            const dialog = document.getElementById('ews-dialog-kirim');
            const pilih = document.getElementById('ewsSatuan');
            const tombol = document.getElementById('ews-tombol-kirim');
            const namai = () => { tombol.textContent = pilih.value ? 'Kirim tiket ke ' + pilih.selectedOptions[0].textContent.replace(' (rekomendasi)', '').replace(' (ditangani sendiri)', '') : 'Kirim tiket'; };
            pilih.addEventListener('change', namai);
            document.getElementById('ews-buka-kirim')?.addEventListener('click', () => { namai(); dialog.showModal(); });
            document.getElementById('ews-batal-kirim').addEventListener('click', () => dialog.close());
            @if ($errors->hasAny($kunciDialog)) namai(); dialog.showModal(); @endif
          })();
        </script>
        @endif

        <section class="ews-related ews-postingan" aria-labelledby="ews-content-title">
          <h3 id="ews-content-title">Postingan{{ $konten->count() > 1 ? ' · '.$konten->count() : '' }}</h3>
          <p>Postingan yang menjadi sumber sentimen ini.</p>
          <div data-batas-ponsel>
          @php if ($konten instanceof \Illuminate\Database\Eloquent\Collection) { $konten->loadMissing('metrik'); } @endphp
          @forelse ($konten as $k)
            <article class="ews-content-item">
              <div><b>{{ \App\Enums\Platform::label((string) $k->platform) }}</b>@if ($k->akun) · {{ $k->akun }}@endif <span>{{ $k->diambil_pada?->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i') }}</span>@if ($k->tautanPublik())<a class="ews-buka-post" href="{{ $k->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka postingan ↗</a>@endif</div>
              {{-- Inti dulu: ringkasan satu kalimat dari autonomus, atau teks yang dipotong di akhir kalimat (bukan "…" di tengah kalimat). Teks utuh di lipatan. --}}
              @php
                $teksUtuh = trim((string) $k->teks);
                $intiPost = filled($k->ringkasan_ai) ? $k->ringkasan_ai : (mb_strlen($teksUtuh) <= 400 ? $teksUtuh : (preg_match('/^.{80,400}[.!?](?=\s|$)/su', $teksUtuh, $potong) ? $potong[0] : \Illuminate\Support\Str::limit($teksUtuh, 400)));
              @endphp
              @if (filled($k->ringkasan_ai))<p class="ews-ringkasan-ai"><span>Ringkasan Autonomus</span>{{ $intiPost }}</p>@else<p>{{ $intiPost }}</p>@endif
              @if ($intiPost !== $teksUtuh)<details class="ews-teks-utuh"><summary>Teks lengkap postingan</summary><p>{{ $teksUtuh }}</p></details>@endif
              {{-- Angka postingan sebagai deret kotak kecil, bukan satu kalimat panjang (4 Des 2026). --}}
              @php $labelSentimen = [-3 => 'perkara berat', -2 => 'keluhan serius', -1 => 'keluhan ringan']; @endphp
              <ul class="ews-post-angka">
                <li><span>Suka</span><b>{{ $k->jumlah_suka !== null ? number_format($k->jumlah_suka, 0, ',', '.') : '—' }}</b></li>
                <li><span>Komentar</span><b>{{ $k->jumlah_komentar !== null ? number_format($k->jumlah_komentar, 0, ',', '.') : '—' }}</b></li>
                <li><span>Share</span><b>{{ $k->jumlah_repost !== null ? number_format($k->jumlah_repost, 0, ',', '.') : '—' }}</b></li>
                <li><span>Interaksi</span><b>{{ number_format($k->engagement, 0, ',', '.') }}</b></li>
                <li class="{{ $k->sentimen === 'negatif' ? 'is-negatif' : '' }}"><span>Sentimen</span><b>{{ ucfirst($k->sentimen ?? 'belum dinilai') }}@if ($k->sentimen === 'negatif' && isset($labelSentimen[(int) $k->skor_sentimen])) <small>{{ $labelSentimen[(int) $k->skor_sentimen] }}</small>@endif</b></li>
              </ul>
              @if (! empty($k->penilaian_ai['awal']['dasar'] ?? null))
                @php $ulangAi = $k->penilaian_ai['ulang'] ?? null; @endphp
                @php $awalAi = $k->penilaian_ai['awal']; $label = fn ($p) => ucfirst($p['sentimen'] ?? '-').' (skor '.str_replace('-', '−', (string) ($p['skor'] ?? 0)).')'; @endphp
                <p class="ews-dasar-ai">
                  @if ($k->cek_ulang_berubah && $ulangAi)
                    <b>Dinilai 2x oleh Autonomus, hasilnya diubah: {{ $label($awalAi) }} → {{ $label($ulangAi) }}</b>
                    <br><b>Alasan penilaian pertama:</b> {{ $awalAi['dasar'] }}
                    <br><b>Alasan penilaian kedua:</b> {{ $ulangAi['dasar'] ?? '-' }}
                  @elseif ($ulangAi)
                    <b>Dinilai 2x oleh Autonomus, hasilnya sama.</b>
                    <br><b>Alasan:</b> {{ $ulangAi['dasar'] ?? $awalAi['dasar'] }}
                  @else
                    <b>Alasan Autonomus:</b> {{ $awalAi['dasar'] }}
                  @endif
                </p>
              @endif
              @include('partials.komentar-terbaca', ['s' => $k])
              @include('alarm._riwayat-metrik', ['sumber' => $k])
            </article>
          @empty<p>Belum ada postingan.</p>@endforelse
          </div>
        </section>

        <dl class="ews-facts">
          <div><dt>Wilayah</dt><dd>{{ $namaWilayah ?? 'Semua wilayah' }}</dd></div>
          {{-- Sebaran sumber cukup jumlah per platform di sini; kartu terpisah di dasar halaman dihapus. --}}
          <div><dt>Sumber</dt><dd>{{ $platformKonten->isNotEmpty() ? $platformKonten->map(fn ($n, $p) => \App\Enums\Platform::label($p).' '.number_format($n, 0, ',', '.'))->implode(' · ') : 'Belum ada sumber' }}</dd></div>
          <div><dt>Tayangan</dt><dd>@if (($terpilih->faktor['impresi'] ?? 0) > 0){{ number_format($terpilih->faktor['impresi'], 0, ',', '.') }}@elseif (($engagement ?? 0) > 0)<span title="Platform belum memberi angka tayangan. Jumlah suka, komentar, dan bagikan dipakai sebagai angka paling sedikit.">Perkiraan paling sedikit {{ number_format($engagement, 0, ',', '.') }}</span>@else<span>Belum ada data</span>@endif</dd></div>
          <div><dt>Topik</dt><dd>{{ $terpilih->labelTopik('Belum ditetapkan') }}</dd></div>
          @if (! empty($entitas))
            <div class="ews-fakta-lebar"><dt>Nama yang disebut</dt><dd class="ews-entitas">@foreach ($entitas as $nama => $jumlah)<span>{{ $nama }}@if ($jumlah > 1) <b class="fd-n">{{ $jumlah }}</b>@endif</span>@endforeach</dd></div>
          @endif
        </dl>
        <div class="ews-metrics" aria-label="Angka data">
          @if ($belumDinilai)
            <div><span>Skor Potensi Viral</span><strong class="is-teks" title="Sentimen postingan belum dinilai Autonomus, jadi skornya belum bisa dihitung.">Belum dinilai</strong></div>
            <div><span>Sentimen negatif</span><strong class="is-teks">Belum dinilai</strong></div>
          @else
            <div><span>Skor Potensi Viral</span><strong title="{{ \App\Support\KeteranganSkor::tooltip() }}">{{ number_format($terpilih->skor, 0, ',', '.') }}<small>%</small></strong></div>
            <div><span>Sentimen negatif</span><strong>{{ $persenNegatif !== null ? $persenNegatif.'%' : '—' }}</strong></div>
          @endif
          <div><span>Interaksi</span><strong>{{ number_format($engagement, 0, ',', '.') }}</strong><small>suka + komentar + share</small></div>
        </div>
        @include('partials.keterangan-metrik')
        @include('partials.keterangan-sentimen', ['sentimenDiperbarui' => $terpilih->dihitung_pada])
        @include('alarm._kurva-sentimen')
        @include('alarm._tren-kasus')
        @include('alarm._rincian-skor')

        {{-- Jawaban "kenapa level ini" dibuat kotak berwarna supaya tidak tenggelam di antara teks. --}}
        <dl class="ews-ringkas">
          <div><dt><span class="badge {{ $negatifTerpilih ? $terpilih->level->kelasBadge() : 'badge-neutral' }}">{{ $negatifTerpilih ? $terpilih->level->label() : $labelBukanNegatif }}</span> karena</dt><dd>{{ $terpilih->alasanSingkat() }}.</dd></div>
          @php $dasarLevel = $terpilih->dasarLevel(); @endphp
          @if ($dasarLevel !== [])
            <div><dt>Dasar penilaian</dt><dd><ul class="ews-dasar-level">@foreach ($dasarLevel as $d)<li>{{ $d }}</li>@endforeach</ul></dd></div>
          @endif
          @php $p = $terpilih->penilaianAutonomus(); @endphp
          @if ($p)
            <div><dt>Penilaian Autonomus</dt><dd>@if ($p['ringkasan'])<p class="ews-ringkas-inti">Ringkasan isi: {{ $p['ringkasan'] }}</p>@endif<ul class="ews-dasar-level">@foreach ($p['baris'] as $b)<li>{{ $b }}</li>@endforeach</ul></dd></div>
          @endif
          @php
            // Level dan status digabung satu daftar, terbaru di atas; level berubah oleh sistem, status oleh pengguna atau sistem.
            $perubahan = $terpilih->riwayatLevel->map(fn ($r) => ['t' => $r->dicatat_pada, 'id' => $r->id, 'level' => true, 'dari' => $r->dari, 'ke' => $r->ke, 'alasan' => $r->alasan, 'oleh' => null])
              ->concat($terpilih->riwayatStatus->map(fn ($r) => ['t' => $r->dicatat_pada, 'id' => $r->id, 'level' => false, 'dari' => $r->dari, 'ke' => $r->ke, 'alasan' => $r->alasan, 'oleh' => $r->oleh?->nama]))
              ->sortByDesc(fn ($x) => [$x['t']->timestamp, $x['id']])->values();
          @endphp
          @if ($perubahan->isNotEmpty())
            <div><dt>Riwayat perubahan</dt><dd>
              <ul class="ews-riwayat-daftar">@include('alarm._riwayat-perubahan', ['daftar' => $perubahan->take(8)])</ul>
              @if ($perubahan->count() > 8)
                <details class="ews-riwayat"><summary>Lihat semua ({{ $perubahan->count() }})</summary><ul class="ews-riwayat-daftar">@include('alarm._riwayat-perubahan', ['daftar' => $perubahan->skip(8)])</ul></details>
              @endif
            </dd></div>
          @endif
        </dl>

        @if ($komentarPanel)
          @include('alarm._komentar')
        @endif

        @if ($operator)
          @php $adaWilayah = $terpilih->satuan_wilayah_id !== null; @endphp
          <div class="ews-wilayah{{ $adaWilayah ? '' : ' kosong' }}" id="ews-wilayah">
            @if (! $adaWilayah)<p><strong>Belum masuk wilayah satuan mana pun.</strong> Sentimen ini belum muncul di Peta dan hanya terlihat Mabes dan Operator Mabes.</p>@endif
            <details @if (! $adaWilayah || $errors->has('satuan_id')) open @endif>
              <summary>{{ $adaWilayah ? 'Ubah wilayah' : 'Tetapkan wilayah' }}</summary>
              <form method="post" action="{{ route('isu.wilayah', $terpilih->id) }}" class="ews-wilayah-form">
                @csrf
                <label for="ewsWilayahBaru">Satuan wilayah</label>
                <select id="ewsWilayahBaru" name="satuan_id" data-cari="Cari satuan" required aria-invalid="{{ $errors->has('satuan_id') ? 'true' : 'false' }}">
                  <option value="" disabled @selected(! old('satuan_id', $terpilih->satuan_wilayah_id))>Pilih satuan</option>
                  @foreach ($satuanWilayahBaru as $pilihan)<option value="{{ $pilihan->id }}" @selected((int) old('satuan_id', $terpilih->satuan_wilayah_id) === $pilihan->id)>{{ $pilihan->nama }}</option>@endforeach
                </select>
                @error('satuan_id')<p class="ews-error" role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="btn btn-sm {{ $adaWilayah ? 'btn-ghost' : 'btn-primary' }}">{{ $adaWilayah ? 'Simpan wilayah' : 'Tetapkan wilayah' }}</button>
              </form>
            </details>
          </div>
        @endif

        {{-- Topik dan rincian selalu tampil: judul lipatan yang selalu terbuka hanya menambah teks tanpa guna. --}}
          <div class="ews-lanjut-isi">
        {{-- Tanpa catatan, ringkasan tersimpan hanya mengulang teks postingan di atas. --}}
        @if ($terpilih->catatan_awal || $terpilih->rekomendasi_awal)
        <div class="ews-summary">
          <strong>Catatan</strong>
          @if ($terpilih->catatan_awal)<p>{{ $terpilih->catatan_awal }}</p>@endif
          @if ($terpilih->rekomendasi_awal)<p class="ews-recommendation">Catatan awal: {{ $terpilih->rekomendasi_awal }}</p>@endif
        </div>
        @endif


        @include('alarm._topik')

        @if ($mentionResmi->isNotEmpty())
          <section class="ews-related ews-mentions" aria-labelledby="ews-mentions-title">
            <h3 id="ews-mentions-title">Disebut akun resmi · {{ $mentionResmi->count() }}</h3>
            <p>Postingan pada sentimen ini yang melibatkan akun resmi satuan.</p>
            @if (! empty($tagSatuan[$terpilih->id]))<p class="fd-why"><span class="fd-chip-alasan">Men-tag {{ implode(', ', $tagSatuan[$terpilih->id]) }}</span></p>@endif
            @foreach ($mentionResmi as $m)
              <article><div><b>{{ $m->sumber?->akun ?? 'Akun tidak diketahui' }}</b> · {{ \App\Enums\Platform::label((string) $m->sumber?->platform) }} <span>{{ $m->sumber?->diambil_pada?->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i') }}</span></div><p>{{ \Illuminate\Support\Str::limit($m->sumber?->teks, 200) }}</p></article>
            @endforeach
          </section>
        @endif

        @if ($tiketTerkait->isNotEmpty())
        <section class="ews-related" aria-labelledby="ews-related-title">
          <h3 id="ews-related-title">Tiket terkait</h3>
          <p>Tiket yang sudah dibuat dari sentimen ini.</p>
          @foreach ($tiketTerkait as $t)
            <a href="/tiket/{{ $t->id }}"><span>{{ $t->nomor }} · {{ $t->satuanTujuan->nama }}
              @if ($t->status->value === 'baru') · Belum dikirim ke satuan tujuan @endif
            </span><span>{{ $t->status->label() }} →</span></a>
          @endforeach
        </section>
        @endif
          </div>
      </section>
      @endif
    </div>

<script>
  // Layar lebar: daftar bergulir sendiri; kartu yang sedang dibuka digulir ke tengah daftar setelah halaman dimuat ulang.
  (() => {
    const l = document.querySelector('.ant-grid:not(.is-tunggal) > .ant-daftar'), k = l?.querySelector('.ant-kartu.is-dipilih');
    if (k && getComputedStyle(l).overflowY === 'auto') l.scrollTop += k.getBoundingClientRect().top - l.getBoundingClientRect().top - (l.clientHeight - k.offsetHeight) / 2;
  })();
</script>
<script src="/assets/js/muat-lagi.js?v={{ filemtime(public_path('assets/js/muat-lagi.js')) }}" defer></script>
@endsection
