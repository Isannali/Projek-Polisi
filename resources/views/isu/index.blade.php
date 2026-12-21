@extends('layouts.app')

@section('judul', 'Daftar sumber data')
@section('petunjuk', 'Semua sumber data di wilayah Anda. Saring atau urutkan untuk menemukan yang perlu diperiksa.')
@section('gaya-c', '1')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush

@section('isi')
@php
  $levelLabel = ['kritis' => 'Kritis', 'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'];
  $topik = $topikSummary;
  $platform = $platformSummary;
  $maksPlatform = max(1, (int) $platform->max());
  $maksTopik = max(1, (int) $topik->max());
  $urutAktif = $filter['urut'] ?? 'level';
  $labelRentangIsu = ($filter['dari'] ?? null) || ($filter['sampai'] ?? null) ? 'jam pilihan' : \App\Support\Rentang::keterangan($filter['rentang'] ?? null);
  $adminKonfigurasi = auth()->user()->punyaHak(\App\Enums\Hak::AdminKonfigurasi);
  $bolehAlarm = auth()->user()->punyaHak(\App\Enums\Hak::MenuAlarm);
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  // Peringkat memakai nilai yang sama dengan yang tampil. Skor atau sebutan sama berarti peringkat sama; bila seluruh halaman sama, tidak ada peringkat.
  $kunciUrut = $urutAktif === 'mention' ? fn ($i) => (int) $i->mention_count : ($urutAktif === 'level' ? fn ($i) => $i->level->urutan().'-'.round($i->skor, 1) : fn ($i) => round($i->skor, 1));
  $semuaSama = $isu->getCollection()->map($kunciUrut)->unique()->count() <= 1;
  $peringkat = []; $sebelumnya = null; $noSebelumnya = 0;
  foreach ($isu->getCollection() as $n => $i) {
    $nilai = $kunciUrut($i);
    $noSebelumnya = $nilai === $sebelumnya ? $noSebelumnya : $isu->firstItem() + $n;
    $peringkat[$i->id] = $noSebelumnya; $sebelumnya = $nilai;
  }
  $tampilPeringkat = $urutAktif !== 'terbaru' && ! $semuaSama;
  $urlIsu = fn (array $ubah) => '/isu'.(($q = http_build_query(array_filter(array_merge(\Illuminate\Support\Arr::except(request()->query(), ['page']), $ubah), fn ($v) => $v !== null && $v !== ''))) ? '?'.$q : '');
  $chip = [];
  if ($filter['platform'] ?? null) { $chip[] = ['label' => 'Platform', 'nilai' => implode(', ', array_map(fn ($p) => \App\Enums\Platform::label($p), array_diff($filter['platform'], ['facebook_group']))), 'hapus' => $urlIsu(['platform' => null])]; }
  foreach (['kata' => 'Kata kunci', 'topik' => 'Topik', 'level' => 'Level', 'rentang' => 'Rentang'] as $k => $n) {
    if (request()->filled($k) && is_string($v = request($k))) {
      $chip[] = ['label' => $n, 'nilai' => match ($k) { 'kata' => '“'.$v.'”', 'level' => $levelLabel[$v] ?? $v, 'rentang' => \App\Support\Rentang::label(\App\Support\Rentang::kode($v)), 'topik' => \App\Support\Kategori::label($v), default => ucfirst(str_replace('_', ' ', $v)) }, 'hapus' => $urlIsu([$k => null])];
    }
  }
  foreach (['dari' => 'Dari', 'sampai' => 'Sampai'] as $k => $n) {
    if ($filter[$k] ?? null) { $chip[] = ['label' => $n, 'nilai' => \Illuminate\Support\Carbon::parse($filter[$k])->translatedFormat('j M H.i'), 'hapus' => $urlIsu([$k => null])]; }
  }
  if ($wilayahFilter['polda']) { $chip[] = ['label' => 'Polda', 'nilai' => $wilayahFilter['poldaPilihan']->firstWhere('id', $wilayahFilter['polda'])?->nama ?? '#'.$wilayahFilter['polda'], 'hapus' => $urlIsu(['polda' => null, 'wilayah' => null])]; }
  if ($wilayahFilter['wilayah']) { $chip[] = ['label' => 'Wilayah', 'nilai' => \App\Models\Satuan::whereKey($wilayahFilter['wilayah'])->value('nama') ?? '#'.$wilayahFilter['wilayah'], 'hapus' => $urlIsu(['wilayah' => null])]; }
  // Badge Filter = chip dari panel Filter, supaya angkanya sama dengan chip yang tampil.
  $jumlahFilter = count(array_filter($chip, fn ($c) => ! in_array($c['label'], ['Kata kunci', 'Level'], true)));
  $kataPantau = \App\Models\KataKunci::query()->orderBy('kata')->pluck('kata');
@endphp

<p style="margin:0"><a class="fd-link" href="/topik">← Kembali ke Topik</a></p>

<section class="fd-toolbar fd-card" aria-label="Cari, saring, dan urutkan sumber data">
  <form method="get" action="/isu" role="search" class="fd-search-row">
    @if (request('level'))<input type="hidden" name="level" value="{{ $filter['level'] }}">@endif
    <span class="fd-search">
      <svg class="icon" aria-hidden="true" width="18" height="18"><use href="#ic-search"/></svg>
      <label for="isu-kata" class="fd-sr">Cari kata kunci pantauan</label>
      <input id="isu-kata" type="search" name="kata" value="{{ $filter['kata'] ?? '' }}" maxlength="100" list="isu-kata-daftar" placeholder="Cari kata kunci pantauan, misalnya banjir…">
      <datalist id="isu-kata-daftar">@foreach ($kataPantau as $kata)<option value="{{ $kata }}"></option>@endforeach</datalist>
    </span>
    <details class="fd-filter">
      <summary class="fd-btn-outline">Filter @if ($jumlahFilter)<span class="fd-badge">{{ $jumlahFilter }}</span>@endif</summary>
      <div class="fd-filter-panel">
        <label>Topik <select name="topik"><option value="">Semua topik</option>@foreach ($topikOptions as $option)<option value="{{ $option }}" @selected(($filter['topik'] ?? '') === $option)>{{ \App\Support\Kategori::label($option) }}</option>@endforeach</select></label>
        @include('partials.pilih-banyak', ['nama' => 'platform', 'label' => 'Platform', 'opsi' => collect(\App\Enums\Platform::urutan())->reject(fn ($p) => $p === \App\Enums\Platform::FacebookGroup)->mapWithKeys(fn ($p) => [$p->value => \App\Enums\Platform::label($p->value)])->all(), 'terpilih' => $filter['platform'] ?? []])
        @include('partials.filter-wilayah', ['prefix' => 'isu', 'wilayahFilter' => $wilayahFilter])
        <label>Rentang <select name="rentang">@foreach (\App\Support\Rentang::opsi() as $key => $label)<option value="{{ $key === 'semua' ? '' : $key }}" @selected(($filter['rentang'] ?? 'semua') === $key)>{{ $label }}</option>@endforeach</select></label>
        <label>Dari jam ({{ \App\Support\Zona::label() }}) <input type="datetime-local" name="dari" value="{{ $filter['dari'] ?? '' }}"></label>
        <label>Sampai jam <input type="datetime-local" name="sampai" value="{{ $filter['sampai'] ?? '' }}"></label>
        <p class="fd-muted" style="margin:0; font-size:12px">Bila Dari atau Sampai diisi, pilihan Rentang tidak dipakai.</p>
        <button type="submit" class="fd-btn fd-btn-primary">Terapkan</button>
        @if (request()->anyFilled(['topik', 'level', 'platform', 'polda', 'wilayah', 'rentang', 'dari', 'sampai', 'kata']))<a class="fd-btn-outline" href="/isu">Atur ulang</a>@endif
      </div>
    </details>
    <button type="submit" class="fd-btn fd-btn-primary fd-cari-btn">Cari</button>
  </form>
  <div class="fd-pill-row">
    <nav class="fd-pills" aria-label="Saring menurut level">
      <span class="fd-pill-label">Level</span>
      <a class="fd-pill {{ ! $filter['level'] ? 'is-aktif' : '' }}" href="{{ $urlIsu(['level' => null]) }}">Semua <span class="fd-n">{{ $angka(collect($perLevel)->sum()) }}</span></a>
      @foreach ($levelLabel as $kode => $label)
        <a class="fd-pill {{ $filter['level'] === $kode ? 'is-aktif' : '' }}" href="{{ $urlIsu(['level' => $kode]) }}">{{ $label }} <span class="fd-n">{{ $angka($perLevel[$kode] ?? 0) }}</span></a>
      @endforeach
    </nav>
  </div>
</section>
@include('partials.baris-hasil', ['jumlah' => $isu->total(), 'satuan' => 'sumber data', 'keterangan' => '· '.$labelRentangIsu, 'chip' => $chip, 'hapusSemua' => '/isu'])

<div class="pc-baris-alat">
  @include('partials.keterangan-sentimen')
</div>
@if ($isu->total() > 0)
  {{-- Centang isu di kartu untuk mengunduh isu itu saja; tanpa centang, unduhan memuat semua isu sesuai filter. --}}
  @php parse_str($exportQuery ?? '', $kueriEkspor); $batasPdf = \App\Http\Controllers\Web\WebController::BATAS_PDF_ISU; @endphp
  <form id="isu-unduh" class="fd-card pc-unduh" method="get" action="/isu/ekspor.xlsx" data-total="{{ $isu->total() }}" data-batas-pdf="{{ $batasPdf }}">
    @foreach ($kueriEkspor as $nama => $nilai)<input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">@endforeach
    <span class="pc-unduh-teks" aria-live="polite"><b data-unduh-judul>Unduh {{ $angka($isu->total()) }} data sesuai filter</b><small data-unduh-catatan>Centang data di bawah untuk mengunduh data tertentu saja.@if ($isu->total() > $batasPdf) PDF memuat {{ $batasPdf }} data teratas.@endif</small></span>
    <span class="pc-unduh-aksi">
      <button type="button" class="pc-unduh-batal" data-unduh-batal hidden>Batal pilih</button>
      <button type="submit" class="fd-btn-outline">Unduh Excel</button>
      <button type="submit" class="fd-btn-outline" formaction="/isu/ekspor.pdf">Unduh PDF</button>
    </span>
  </form>
@endif
@include('partials.scrap-catatan', ['kelas' => 'pc-catatan pc-catatan-kuning'])

<div class="fd-grid">
  <section class="fd-feed" aria-label="Daftar sumber data">
    @forelse ($isu as $item)
      @php
        $sentimenItem = $item->sumber->countBy('sentimen');
        $negatif = $item->sumber->isNotEmpty() ? (int) round(($sentimenItem['negatif'] ?? 0) / $item->sumber->count() * 100) : null;
      @endphp
      <article class="fd-card fd-topik lvl-{{ $item->level->value }}" aria-labelledby="isu-{{ $item->id }}">
        <div class="fd-bar" aria-hidden="true"></div>
        <div class="fd-topik-isi">
          <div class="fd-judul-row">
            <label class="pc-pilih"><input type="checkbox" name="id[]" value="{{ $item->id }}" form="isu-unduh"><span class="sr-only">Pilih untuk diunduh: {{ $item->judul() }}</span></label>
            @if ($tampilPeringkat)<span class="pc-rk" aria-label="Peringkat {{ $peringkat[$item->id] }}">{{ $peringkat[$item->id] }}</span>@endif
            @php $berita = $item->beritaUtama(); @endphp
            <h2 id="isu-{{ $item->id }}">@if ($berita)<a class="pc-judul-tautan" href="{{ $berita->tautanPublik() }}" target="_blank" rel="noopener noreferrer">{{ $item->judul() }}<span aria-hidden="true"> ↗</span><span class="sr-only"> (buka berita di tab baru)</span></a>@else{{ $item->judul() }}@endif</h2>
            <span class="fd-lvl">{{ mb_strtoupper($item->level->label()) }}</span>
          </div>
          @if ($item->keteranganJudul())<p class="pc-catatan">{{ $item->keteranganJudul() }}</p>@endif
          <div class="fd-meta">
            <span class="fd-muted">{{ $item->labelTopik() }} · {{ $angka($item->mention_count) }} sebutan · {{ $item->dihitung_pada?->locale('id')->diffForHumans() ?? 'waktu tidak tercatat' }}@if ($negatif !== null) · {{ $negatif }}% postingan negatif @endif</span>
          </div>
          <div class="pc-skor">
            <span class="sr-only">{{ $item->alasanLevel() }}.</span>
            <span aria-hidden="true">@include('partials.chip-alasan', ['alasan' => $item->rincianAlasan()])</span>
          </div>
          <div class="fd-aksi">
            <span class="fd-aksi-tombol">
              @if (! empty($scrapNow) && $item->kata_kunci_id && $scrapNow['aktif'] && ! $scrapNow['menunggu'])
                <form method="post" action="/isu/{{ $item->id }}/scrap-now" onsubmit="return confirm('Jalankan pengambilan data sekarang? Proses ini memakai kredit pengambilan.')">@csrf
                  <button type="submit" class="fd-btn fd-btn-ghost" title="Ambil ulang data untuk kata kunci sumber data ini">Scrap topik ini</button>
                </form>
              @endif
              <a class="fd-btn-outline" href="{{ route('isu.laporan.pdf', $item->id) }}">Unduh PDF</a>
              @if ($berita)<a class="fd-btn-outline" href="{{ $berita->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka berita <span aria-hidden="true">↗</span></a>@endif
              @if ($bolehAlarm)<a class="fd-btn fd-btn-primary" href="/alarm?id={{ $item->id }}">Lihat sentimen</a>@elseif (isset($tiketPerIsu[$item->id]))<a class="fd-btn fd-btn-primary" href="/tiket/{{ $tiketPerIsu[$item->id] }}">Lihat tiket</a>@endif
            </span>
          </div>
        </div>
      </article>
    @empty
      <div class="fd-card fd-kosong">
        @if (request()->anyFilled(['topik', 'level', 'platform', 'polda', 'wilayah', 'rentang', 'dari', 'sampai', 'kata']))
          <h2>Tidak ada sumber data yang cocok dengan filter ini.</h2>
          @if (request()->filled('kata'))<p>Kotak cari hanya mencari kata kunci pantauan (pilih dari daftar). Platform, wilayah, dan topik ada di Filter.</p>@endif
          <a class="fd-btn fd-btn-primary" href="/isu">Hapus semua filter</a>
        @else
          <h2>Wilayah Anda belum punya sumber data.</h2>
          <p>Data muncul sendiri dari pemantauan kata kunci tiap jam, saat banyak postingan serupa muncul di wilayah Anda.</p>
          @if ($adminKonfigurasi)<a class="fd-btn fd-btn-primary" href="/admin/konfigurasi">Atur kata kunci pantauan</a>@else<p>Kata kunci pantauan diatur oleh admin. Hubungi admin bila sumber data seharusnya sudah ada.</p>@endif
        @endif
      </div>
    @endforelse
    @if ($isu->hasPages())<nav class="fd-foot" aria-label="Halaman daftar sumber data">{{ $isu->links() }}</nav>@endif
  </section>

  <aside class="fd-rail">
    <section class="fd-card fd-rail-card" aria-labelledby="isu-topik-judul">
      <h2 class="fd-rt" id="isu-topik-judul">Topik paling sering muncul</h2>
      <p class="pc-catatan">Jumlah data pada hasil filter, per topik kata kunci.</p>
      @if ($topik->isEmpty())<p class="pc-catatan">Belum ada topik.</p>@else
      <div class="fd-bars">
        @foreach ($topik as $nama => $jumlah)
          @if ($nama !== 'Tanpa topik')<a class="pc-tautan" href="{{ '/isu?'.http_build_query(array_filter(['topik' => $nama] + \Illuminate\Support\Arr::except(request()->query(), ['topik', 'page']))) }}">{{ \App\Support\Kategori::label($nama) }}</a>@else<span>{{ $nama }}</span>@endif
          <span class="fd-meter"><i style="width:{{ $jumlah / $maksTopik * 100 }}%"></i></span>
          <b class="fd-n">{{ $jumlah }}</b>
        @endforeach
      </div>
      @endif
    </section>
    <section class="fd-card fd-rail-card" aria-labelledby="isu-platform-judul">
      <h2 class="fd-rt" id="isu-platform-judul">Konten per platform</h2>
      <p class="pc-catatan">Konten yang terhubung ke data pada hasil filter. Satu konten bisa terkait lebih dari satu data.</p>
      @if ($platform->isEmpty())<p class="pc-catatan">Belum ada konten terhubung ke data pada hasil filter.</p>@else
      <div class="fd-bars">
        @foreach ($platform as $kode => $jumlah)
          <span>{{ \App\Enums\Platform::label((string) $kode) }}</span>
          <span class="fd-meter"><i style="width:{{ $jumlah / $maksPlatform * 100 }}%"></i></span>
          <b class="fd-n">{{ $angka($jumlah) }}</b>
        @endforeach
      </div>
      @endif
    </section>
  </aside>
</div>
@include('partials.scrap-status')
<script>
  (() => {
    const form = document.getElementById('isu-unduh');
    if (!form) return;
    const kotak = () => [...document.querySelectorAll('input[form="isu-unduh"][name="id[]"]')];
    const judul = form.querySelector('[data-unduh-judul]'), catatan = form.querySelector('[data-unduh-catatan]'), batal = form.querySelector('[data-unduh-batal]');
    const awal = [judul.textContent, catatan.textContent];
    const perbarui = () => {
      const n = kotak().filter((k) => k.checked).length;
      judul.textContent = n ? `${n} data dipilih` : awal[0];
      catatan.textContent = n ? 'Unduhan hanya memuat data yang dicentang.' : awal[1];
      batal.hidden = !n;
      form.classList.toggle('is-pilih', n > 0);
    };
    document.addEventListener('change', (e) => { if (e.target.matches('input[form="isu-unduh"]')) perbarui(); });
    batal.addEventListener('click', () => { kotak().forEach((k) => { k.checked = false; }); perbarui(); });
  })();
</script>
@endsection
