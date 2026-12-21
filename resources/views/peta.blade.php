@extends('layouts.app')

@section('judul', 'Peta')
@section('gaya-c', '1')

@push('kepala')
<link rel="stylesheet" href="/assets/vendor/leaflet/leaflet.css">
@endpush
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush

@section('isi')
@php
  $aktif = \App\Support\Pilihan::kueri($filter);
  $filterQuery = http_build_query($aktif);
  $urlPeta = fn (array $ubah) => '/peta'.(($q = http_build_query(array_filter(array_merge($aktif, $ubah), fn ($nilai) => $nilai !== null))) ? '?'.$q : '');
  $urlRincian = fn (string $metrik, $id = null) => '/peta/rincian/'.$metrik.($filterQuery || $id ? '?'.$filterQuery.($filterQuery && $id ? '&' : '').($id ? 'satuan='.$id : '') : '');
  $rankingAtensi = $peringkatAtensi->filter(fn ($r) => $r['skor'] > 0);
  // Daftar mengisi tinggi kartu dan menggulir sendiri; 10 cukup tanpa menyisakan ruang kosong di layar lebar.
  $rankingAktif = $rankingAtensi->take(10);
  $urlTingkat = fn (string $kode) => $urlPeta(['level' => $kode]).'#pg-peta-atensi';
  $kedalaman = fn ($item) => count(array_filter(explode('/', (string) $item->path)));
  $dasarKedalaman = $satuan->isEmpty() ? 0 : $satuan->map($kedalaman)->min();
  $labelWaktu = $filter['periode'] !== null ? \App\Support\Rentang::keterangan($filter['periode']) : (($filter['dari'] || $filter['sampai']) ? 'rentang tanggal terpilih' : 'semua waktu');
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  // Chip memakai teks ringkasFilter dari controller; kunci hapusnya dicocokkan dari labelnya.
  $kunciChip = ['Tingkat' => ['tingkat'], 'Periode' => ['periode'], 'Platform' => ['platform'], 'Sentimen' => ['sentimen'], 'Polda' => ['polda'], 'Tanggal' => ['dari', 'sampai']];
  $chip = $ringkasFilter->map(function (string $teks) use ($kunciChip, $urlPeta) {
    [$label, $nilai] = explode(': ', $teks, 2);

    return ['label' => $label, 'nilai' => $nilai, 'hapus' => $urlPeta(array_fill_keys($kunciChip[$label] ?? [], null))];
  })->all();
  $jumlahFilter = collect(['tingkat', 'polda', 'platform', 'sentimen'])->filter(fn ($k) => $filter[$k] !== null)->count() + ($filter['dari'] || $filter['sampai'] ? 1 : 0);
@endphp

<div class="pt-layar">
<section class="fd-toolbar fd-card" aria-label="Saring peta">
  <form method="get" action="/peta" class="fd-search-row">
    @if (request('level'))<input type="hidden" name="level" value="{{ request('level') }}">@endif
    <details class="fd-filter" @if (request()->anyFilled(['dari', 'sampai']) && ! $filter['dari'] && ! $filter['sampai']) open @endif>
      <summary class="fd-btn-outline">Filter @if ($jumlahFilter)<span class="fd-badge">{{ $jumlahFilter }}</span>@endif</summary>
      <div class="fd-filter-panel">
        <label for="pgPolda">Polda
          <select id="pgPolda" name="polda" data-cari="Cari Polda">
            <option value="">{{ $levelMabes ? 'Seluruh Indonesia' : 'Semua Polda' }}</option>
            @foreach ($opsiPolda as $itemPolda)<option value="{{ $itemPolda->id }}" @selected($filter['polda'] === $itemPolda->id)>{{ $itemPolda->nama }}</option>@endforeach
          </select>
        </label>
        @include('partials.pilih-banyak', ['nama' => 'tingkat', 'label' => 'Tingkat data', 'opsi' => $opsiTingkat, 'terpilih' => $filter['tingkat'] ?? []])
        @include('partials.pilih-banyak', ['nama' => 'platform', 'label' => 'Platform', 'opsi' => $opsiPlatform, 'terpilih' => $filter['platform'] ?? []])
        @include('partials.pilih-banyak', ['nama' => 'sentimen', 'label' => 'Sentimen', 'opsi' => $opsiSentimen, 'terpilih' => $filter['sentimen'] ?? []])
        <label for="pgDari">Dari tanggal <input id="pgDari" type="date" name="dari" value="{{ $filter['dari'] }}"></label>
        <label for="pgSampai">Sampai tanggal <input id="pgSampai" type="date" name="sampai" value="{{ $filter['sampai'] }}"></label>
        <button type="submit" class="fd-btn fd-btn-primary">Terapkan</button>
        <a class="fd-btn-outline" href="/peta">Atur ulang</a>
      </div>
    </details>
    <label for="pgPeriode" class="fd-urut-label">Periode</label>
    <select id="pgPeriode" name="periode" class="fd-select" onchange="this.form.requestSubmit()">
      @foreach ($opsiPeriode as $kode => $nama)<option value="{{ $kode === 'semua' ? '' : $kode }}" @selected(($filter['periode'] ?? 'semua') === $kode)>{{ $nama }}</option>@endforeach
    </select>
  </form>
</section>
@if ($chip)
@include('partials.baris-hasil', [
  'jumlah' => $totalPostingan, 'satuan' => 'postingan berbeda',
  'chip' => $chip, 'hapusSemua' => '/peta',
])
@endif

<div class="fd-grid pc-peta">
  <section class="fd-card pc-card pt-kartu" aria-labelledby="pg-peta-titik">
    <div class="pc-kepala">
      <h2 id="pg-peta-titik">{{ $levelMabes ? 'Sebaran postingan Indonesia' : 'Sebaran postingan' }}</h2>
      <p>{{ $filterAktif ? 'sesuai filter' : 'semua platform dan tingkat' }} · {{ $labelWaktu }}</p>
    </div>
    {{-- Empat ubin angka: label kecil di atas, angka besar di bawah; seluruh ubin bisa diklik untuk membuka daftarnya. Warna titiknya sama dengan titik di peta. --}}
    <div class="pt-angka">
      @foreach ([
        ['postingan', 'Postingan berbeda', $totalPostingan, 'lain'],
        ['tiket', 'Tiket terbuka', $tiketBuka->sum(), 'proses'],
        ['sla', 'Tiket terlambat', $tiketLewat->sum(), $tiketLewat->sum() > 0 ? 'alarm' : 'selesai'],
        ['satuan', 'Satuan dipantau', $satuan->count(), 'satuan'],
      ] as [$metrikUbin, $labelUbin, $nilaiUbin, $warnaUbin])
        <a class="pt-ubin{{ $warnaUbin === 'alarm' ? ' is-alarm' : '' }}" href="{{ $urlRincian($metrikUbin) }}" aria-label="{{ $labelUbin }}: {{ $angka($nilaiUbin) }}. Buka daftarnya.">
          <span class="pt-ubin-label">@if ($warnaUbin)<i class="pc-sw pc-sw-{{ $warnaUbin }}" aria-hidden="true"></i>@endif{{ $labelUbin }}</span>
          <b class="fd-n">{{ $angka($nilaiUbin) }}</b>
          <svg class="icon pt-ubin-panah" aria-hidden="true" width="16" height="16"><use href="#ic-arrow-right"/></svg>
        </a>
      @endforeach
    </div>
    @if ($tanpaWilayah > 0)
      <p class="pt-tanpa" role="note"><span><b>{{ $angka($tanpaWilayah) }} postingan belum punya wilayah</b>, jadi belum tampil di peta.</span> @alarm<a href="/alarm?tanpa_wilayah=1&amp;verifikasi=semua">Tetapkan wilayahnya →</a>@endalarm</p>
    @endif
    <div class="pt-bingkai">
      <div id="peta-satuan" data-penanda="{{ json_encode($penanda) }}" data-filter="{{ $filterQuery }}" data-bingkai="{{ json_encode($bingkai) }}" role="region" aria-label="Peta satuan. Titik lebih besar berarti lebih banyak postingan. Klik titik untuk rincian."></div>
      @if ($penanda->isEmpty())
        <p class="pc-catatan pt-kosong">Belum ada titik di peta. Satuan di wilayah ini belum punya postingan, data, atau tiket, atau letak petanya belum diisi.</p>
      @endif
    </div>
    {{-- Legenda di bawah peta, bukan menumpang di atasnya: titik di Jawa dan Sumatra tidak tertutup. --}}
    <div class="pc-legenda pt-legenda" aria-label="Cara membaca titik di peta">
      <b>Warna titik</b>
      <span><i class="pc-sw pc-sw-alarm" aria-hidden="true"></i>Ada tiket terlambat</span>
      <span><i class="pc-sw pc-sw-proses" aria-hidden="true"></i>Sedang ditangani</span>
      <span><i class="pc-sw pc-sw-selesai" aria-hidden="true"></i>Sudah tertangani</span>
      <span><i class="pc-sw pc-sw-lain" aria-hidden="true"></i>Belum ada tiket</span>
      <small>Titik lebih besar = lebih banyak postingan</small>
    </div>
  </section>

  <section class="fd-card fd-rail-card pt-atensi" aria-labelledby="pg-peta-atensi-judul" id="pg-peta-atensi">
    <div class="pt-atensi-kepala">
      <h2 class="fd-rt" id="pg-peta-atensi-judul">Paling perlu perhatian per {{ $labelTingkat[$tingkatAtensi] }}</h2>
      <p class="pc-catatan">Urutannya: tiket terlambat dihitung paling berat, lalu sentimen, lalu tiket terbuka.</p>
    </div>
    @if ($tingkatTersedia->count() > 1)
      <nav class="fd-pills" aria-label="Tingkat peringkat perhatian">
        @foreach ($labelTingkat as $kode => $nama)
          @if ($tingkatTersedia->contains($kode))<a class="fd-pill {{ $tingkatAtensi === $kode ? 'is-aktif' : '' }}" href="{{ $urlTingkat($kode) }}" @if ($tingkatAtensi === $kode) aria-current="page" @endif>{{ $nama }}</a>@endif
        @endforeach
      </nav>
    @endif
    <ol class="pc-rank">
      @forelse ($rankingAktif as $r)
        <li>
          <a href="{{ $urlRincian($r['buka'] > 0 ? 'tiket' : 'postingan', $r['id']) }}" class="{{ $r['lewat'] > 0 ? 'is-lewat' : '' }}" aria-label="Lihat {{ $r['buka'] > 0 ? 'tiket terbuka' : 'postingan' }} untuk {{ $r['nama'] }}">
            <span class="pc-rk" aria-hidden="true">{{ $loop->iteration }}</span>
            <span class="pc-rank-isi">
              <b>{{ $r['nama'] }}</b>
              <span>@if ($r['lewat'] > 0)<em class="pt-st">{{ $angka($r['lewat']) }} tiket terlambat</em> · @endif<span class="pt-st">{{ $angka($r['buka']) }} tiket terbuka</span> · <span class="pt-st">{{ $angka($r['isu']) }} sentimen</span> · <span class="pt-st">{{ $angka($r['postingan']) }} postingan</span></span>
            </span>
          </a>
        </li>
      @empty
        <li class="pc-catatan">{{ $tingkatTersedia->isEmpty() ? 'Belum ada Polda dalam wilayah Anda.' : 'Belum ada sentimen atau tiket di tingkat '.$labelTingkat[$tingkatAtensi].'. Peringkat muncul saat pemantauan menemukan sentimen atau Mabes mengirim tiket ke wilayah ini.' }}</li>
      @endforelse
    </ol>
    <p class="pt-atensi-kaki">
      @if ($rankingAtensi->count() > $rankingAktif->count())<span>{{ $rankingAktif->count() }} teratas dari {{ $rankingAtensi->count() }}.</span>@endif
      @if ($satuan->isNotEmpty())<button type="button" class="fd-link pt-semua" onclick="document.getElementById('pg-peta-rincian').showModal()">Rincian semua satuan →</button>@endif
    </p>
  </section>
</div>
</div>

<style>
  /* Angka dan satuannya tidak dipisah baris; baris hanya patah di antara statistik. */
  .pc-rank-isi .pt-st { white-space:nowrap; }
  /* Layar lebar: kartu perhatian setinggi isinya, bukan ditarik setinggi peta. */
  @media (min-width:1101px) { .pt-atensi { align-self:start; max-height:100%; } }
</style>
<dialog class="pt-dialog" aria-labelledby="pg-peta-rincian-judul" id="pg-peta-rincian">
  <div class="pc-kepala">
    <div><h2 id="pg-peta-rincian-judul">Jumlah per satuan</h2><p>{{ $satuan->count() }} satuan · {{ $labelWaktu }}. Klik nama satuan untuk melihat postingannya.</p></div>
    <form method="dialog"><button class="fd-btn-outline">Tutup</button></form>
  </div>
  <div class="pt-dialog-isi">
  <table class="pc-tabel pc-tabel-rata">
    <colgroup><col><col class="pc-kol-jenis">@for ($i = 0; $i < 5; $i++)<col class="pc-kol-angka">@endfor</colgroup>
    <thead>
      <tr>
        <th scope="col">Satuan</th>
        <th scope="col">Kesatuan</th>
        <th scope="col" class="num">Postingan berbeda</th>
        <th scope="col" class="num">Suka tercatat</th>
        <th scope="col" class="num">Komentar tercatat</th>
        <th scope="col" class="num">Tiket terbuka</th>
        <th scope="col" class="num">Terlambat penanganan</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($satuan as $item)
        @php($metrik = $metrikPerUnit[$item->id] ?? ['suka' => ['total' => null, 'tercatat' => 0], 'komentar' => ['total' => null, 'tercatat' => 0], 'postingan' => 0])
        <tr>
          <th scope="row" class="pc-tier-{{ min(3, max(0, $kedalaman($item) - $dasarKedalaman)) }}"><a href="{{ $urlRincian('postingan', $item->id) }}">{{ $item->nama }}</a></th>
          <td data-label="Kesatuan">{{ ucfirst($item->jenis) }}</td>
          <td class="num" data-label="Postingan berbeda">{{ $angka($postingan[$item->id] ?? 0) }}</td>
          <td class="num" data-label="Suka tercatat">{{ $metrik['suka']['total'] !== null ? $angka($metrik['suka']['total']) : '—' }}@if ($metrik['suka']['tercatat'] > 0) <small title="{{ $metrik['suka']['tercatat'] }} dari {{ $metrik['postingan'] }} postingan punya angka suka; platform tidak selalu mengirim angkanya.">dari {{ $angka($metrik['suka']['tercatat']) }} postingan</small>@else<small class="pc-kosong-baris" aria-hidden="true">&nbsp;</small>@endif</td>
          <td class="num" data-label="Komentar tercatat">{{ $metrik['komentar']['total'] !== null ? $angka($metrik['komentar']['total']) : '—' }}@if ($metrik['komentar']['tercatat'] > 0) <small title="{{ $metrik['komentar']['tercatat'] }} dari {{ $metrik['postingan'] }} postingan punya angka komentar; platform tidak selalu mengirim angkanya.">dari {{ $angka($metrik['komentar']['tercatat']) }} postingan</small>@endif</td>
          <td class="num" data-label="Tiket terbuka">{{ $tiketBuka[$item->id] ?? 0 }}</td>
          <td class="num {{ ($tiketLewat[$item->id] ?? 0) > 0 ? 'is-merah' : '' }}" data-label="Terlambat penanganan">{{ $tiketLewat[$item->id] ?? 0 }}</td>
        </tr>
      @empty
        <tr><td colspan="7">Tidak ada satuan dalam wilayah Anda. Satuan diatur di Master Data oleh admin.</td></tr>
      @endforelse
    </tbody>
  </table>
  </div>
</dialog>

@push('skrip')
<script src="/assets/vendor/leaflet/leaflet.js"></script>
<script>
  // Isi halaman ditukar tanpa muat ulang saat filter diganti (ganti-isi.js): peta dipasang ulang di elemen baru lewat sas:isi-baru.
  var petaSatuan, amatPetaSatuan;
  // Satu layar: tinggi halaman = sisa layar di bawah kepala, supaya tidak perlu menggulir (CSS memakainya hanya di layar lebar).
  function ukurLayarPeta() {
    var layar = document.querySelector('.pt-layar');
    if (!layar) return;
    var bawah = parseFloat(getComputedStyle(layar.parentElement).paddingBottom) || 0;
    // Yang bergulir .app-main di tablet dan desktop, jendela di ponsel: keduanya dikurangkan supaya hasilnya sama walau halaman sedang tergulir
    // (sesudah isi ditukar, gulir ke #jangkar terjadi sebelum tinggi ini dipasang).
    var utama = layar.closest('.app-main');
    var tinggi = Math.max(360, window.innerHeight - layar.getBoundingClientRect().top - window.scrollY - (utama ? utama.scrollTop : 0) - bawah);
    layar.style.setProperty('--pt-tinggi', tinggi + 'px');
    // Isi kartu lebih tinggi dari jatahnya (catatan kuning, legenda patah baris): halaman dipertinggi dan digulir, isi tidak bocor keluar kartu.
    var kartu = layar.querySelector('.pt-kartu');
    if (kartu && matchMedia('(min-width:1101px) and (min-height:560px)').matches) {
      var lebih = kartu.scrollHeight - kartu.clientHeight;
      if (lebih > 0) layar.style.setProperty('--pt-tinggi', (tinggi + lebih) + 'px');
    }
  }
  window.addEventListener('resize', ukurLayarPeta);
  window.addEventListener('load', ukurLayarPeta);
  function pasangPeta() {
    var wadah = document.getElementById('peta-satuan');
    if (!wadah) return;
    var penanda = JSON.parse(wadah.dataset.penanda);
    var filterQuery = wadah.dataset.filter;
    var labelPlatform = { tiktok: 'TikTok', instagram: 'Instagram', facebook: 'Facebook', facebook_group: 'Grup Facebook', threads: 'Threads', x: 'X', youtube: 'YouTube', media_online: 'Media online' };
    ukurLayarPeta();
    if (petaSatuan) { petaSatuan.remove(); amatPetaSatuan.disconnect(); }
    // Zoom tanpa pembulatan (sama dengan Ringkasan): bingkai Polda pas di layar, tidak melebar karena dibulatkan ke bawah.
    var peta = petaSatuan = L.map(wadah, { zoomSnap: 0 }).setView([-2.5, 118], 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(peta);

    function escapeHtml(teks) {
      return String(teks).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
      });
    }

    var titik = [];
    var lingkaran = [];
    // Skala titik mengikuti zoom (kecil di tampilan nasional, penuh saat didekati); urutan tetap mengikuti jumlah postingan, minimal radius 6.
    function radiusTitik(dasar) {
      var f = Math.min(1, Math.max(0.35, (peta.getZoom() - 3) / 5));
      return 6 + (dasar - 6) * f;
    }
    // Terbesar digambar lebih dulu agar titik kecil di atasnya tetap bisa diklik.
    penanda.slice().sort(function (a, b) { return b.postingan - a.postingan; }).forEach(function (p) {
      var koordinat = [p.lintang, p.bujur];
      // Ukuran titik mengodekan volume; warna mengodekan tahap penanganan, yang terburuk menang.
      var alarm = p.tiketLewat > 0;
      var tahap = alarm ? 'pt-dot-alarm' : (p.tiketBuka > 0 ? 'pt-dot-proses' : (p.tiketSelesai > 0 ? 'pt-dot-selesai' : 'pt-dot-lain'));
      var radius = Math.min(18, 7 + Math.log2(p.postingan + 1) * 2);
      // Koordinat satuan yang salah isi (di luar kotak Indonesia) tetap digambar, tetapi tidak ikut menentukan bingkai peta.
      if (p.lintang > -12 && p.lintang < 7 && p.bujur > 94 && p.bujur < 142) titik.push(koordinat);
      var cincin = alarm ? L.circleMarker(koordinat, { radius: radius + 4, className: 'pt-pulse', interactive: false, fill: false, weight: 2 }).addTo(peta) : null;
      var dot = L.circleMarker(koordinat, { radius: radius, weight: 2, className: 'pt-dot ' + tahap, fillOpacity: 0.95 });
      lingkaran.push({ dot: dot, cincin: cincin, dasar: radius });
      dot.addTo(peta)
        .bindPopup((function () {
          var platform = Object.keys(p.platform || {}).filter(function (k) { return p.platform[k] > 0; }).map(function (k) {
            return escapeHtml(labelPlatform[k] || k) + ': ' + p.platform[k];
          }).join('<br>');
          var suka = p.metrik.suka.total === null ? '—' : Number(p.metrik.suka.total).toLocaleString('id-ID');
          var komentar = p.metrik.komentar.total === null ? '—' : Number(p.metrik.komentar.total).toLocaleString('id-ID');
          var queryUnit = (filterQuery ? filterQuery + '&' : '') + 'satuan=' + encodeURIComponent(p.id);
          return '<strong>' + escapeHtml(p.nama) + '</strong><br>Postingan berbeda: ' + p.postingan +
            (platform ? '<br>' + platform : '<br>Belum ada postingan terhubung') +
            '<br>Suka: ' + suka + ' (' + p.metrik.suka.tercatat + '/' + p.metrik.postingan + ' postingan ada angkanya)' +
            '<br>Komentar: ' + komentar + ' (' + p.metrik.komentar.tercatat + '/' + p.metrik.postingan + ' postingan ada angkanya)' +
            '<br>Sentimen: ' + p.isu + '<br>Tiket terbuka: ' + p.tiketBuka + '<br>Terlambat penanganan: ' + p.tiketLewat + '<br>Sudah tertangani: ' + p.tiketSelesai +
            (p.postingan > 0 ? '<br><a href="/peta/rincian/postingan?' + queryUnit + '">Lihat postingan</a>' : '') +
            (p.tiketBuka > 0 ? '<br><a href="/peta/rincian/tiket?' + queryUnit + '">Lihat tiket terbuka</a>' : '') +
            (p.tiketLewat > 0 ? '<br><a href="/peta/rincian/sla?' + queryUnit + '">Lihat tiket terlambat penanganan</a>' : '');
        })());
    });
    function ukurTitik() {
      lingkaran.forEach(function (l) {
        var r = radiusTitik(l.dasar);
        l.dot.setRadius(r);
        if (l.cincin) l.cincin.setRadius(r + 4);
      });
    }
    peta.on('zoomend', ukurTitik);
    var bingkai = JSON.parse(wadah.dataset.bingkai);
    if (bingkai) {
      // Satu Polda: peta dibuka di wilayah Polda itu, ada titik atau tidak.
      peta.fitBounds(bingkai, { animate: false });
    } else if (titik.length > 0) {
      // Tanpa animasi: peta bisa dibuang (filter diganti) saat animasi masih jalan, dan Leaflet lalu galat di langkah animasi berikutnya.
      peta.fitBounds(titik, { padding: [40, 40], maxZoom: 12, animate: false });
    }
    ukurTitik();
    // Tinggi bingkai mengikuti layar; Leaflet perlu diberi tahu saat ukurannya berubah.
    amatPetaSatuan = new ResizeObserver(function () { peta.invalidateSize(); });
    amatPetaSatuan.observe(wadah);
  }
  pasangPeta();
  document.addEventListener('sas:isi-baru', pasangPeta);
</script>
@endpush
@endsection
