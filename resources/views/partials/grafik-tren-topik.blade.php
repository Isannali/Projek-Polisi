{{-- Tren topik 7 hari: satu bidang grafik bersama (sumbu = jumlah postingan per hari) dengan satu kurva per topik,
     berwarna menurut level sentimen tertingginya. Daftar di kiri = topik yang sedang tren, level tertinggi di atas.
     Memilih satu topik menebalkan kurvanya (area bergradasi + penanda puncak) dan membuka berita yang sedang tren.
     Bidang grafik melar mengikuti kartunya: garis memakai non-scaling-stroke, angka sumbu dan penanda berupa HTML,
     jadi hurufnya tidak ikut melar atau mengecil. --}}
@php
  // Rona = level (merah Kritis, jingga Tinggi, kuning Sedang, hijau Rendah); topik selevel dibedakan tingkat gelap-terangnya,
  // dan mulai topik keempat di level yang sama garisnya putus-putus, supaya tiap kurva bisa dikenali sendiri.
  $rona = ['kritis' => ['#DC2626', '#7F1D1D', '#F87171'], 'tinggi' => ['#EA580C', '#9A3412', '#FB923C'], 'sedang' => ['#EAB308', '#A16207', '#FACC15'], 'rendah' => ['#16A34A', '#14532D', '#4ADE80'], 'kosong' => ['#64748B', '#334155', '#94A3B8']];
  $namaLevel = ['kritis' => 'Kritis', 'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah', 'kosong' => 'Belum ada sentimen'];
  // Topik yang levelnya paling tinggi di atas; di level yang sama, yang paling banyak dibicarakan.
  usort($tren, fn ($a, $b) => [$b['level']?->urutan() ?? -1, $b['total']] <=> [$a['level']?->urutan() ?? -1, $a['total']]);
  $tanggal = $tren ? array_keys($tren[0]['hari']) : [];
  $n = count($tanggal);
  // Perkiraan besok: hari ini digenapkan sehari penuh, lalu ditambah setengah selisihnya dengan dua hari lalu (App\Support\PerkiraanBesok).
  $ramal = fn (array $v) => \App\Support\PerkiraanBesok::dari($v);
  // Status arah dari hari ini lawan kemarin: naik lebih dari 10% = Memanas, turun lebih dari 10% = Mereda, selain itu Stabil.
  $arahStatus = function (array $v): array {
      $kini = (int) end($v); $lalu = count($v) >= 2 ? (int) $v[count($v) - 2] : 0;
      $kode = $lalu === 0 ? ($kini > 0 ? 'panas' : 'stabil') : ($kini > $lalu * 1.1 ? 'panas' : ($kini < $lalu * 0.9 ? 'reda' : 'stabil'));
      $selisih = $kini - $lalu;
      return ['kelas' => 'is-'.$kode, 'label' => ['panas' => 'Memanas', 'reda' => 'Mereda', 'stabil' => 'Stabil'][$kode],
          'alasan' => $selisih > 0 ? '+'.number_format($selisih, 0, ',', '.').' postingan vs kemarin' : ($selisih < 0 ? '−'.number_format(-$selisih, 0, ',', '.').' postingan vs kemarin' : 'sama dengan kemarin')];
  };
  foreach ($tren as $i => $t) {
      $v = array_values($t['hari']);
      $tren[$i]['besok'] = $ramal($v); $tren[$i]['status'] = $arahStatus($v);
  }
  $jumlahHari = [];
  foreach ($tren as $t) { foreach (array_values($t['hari']) as $j => $v) { $jumlahHari[$j] = ($jumlahHari[$j] ?? 0) + $v; } }
  ksort($jumlahHari);
  $statusSemua = $jumlahHari ? $arahStatus(array_values($jumlahHari)) : null;
  $maks = max(4, ...array_map(fn ($t) => max(max($t['hari']), $t['besok']), $tren ?: [['hari' => [0], 'besok' => 0]]));
  // Langkah sumbu dibulatkan ke 1/1,5/2/2,5/3/4/5/6/7,5 x 10^n (mis. 577 -> 150, sumbu 0-600) supaya angkanya mudah dibaca; tanpa pecahan.
  $kasar = $maks / 4; $pangkat = 10 ** floor(log10($kasar));
  $langkah = (int) collect([1, 1.5, 2, 2.5, 3, 4, 5, 6, 7.5, 10])->map(fn ($m) => $m * $pangkat)->first(fn ($v) => $v >= $kasar && fmod($v, 1) == 0);
  $yMaks = $langkah * 4;
  $angka = fn (int $v) => number_format($v, 0, ',', '.');
  $tgl = fn (string $t) => \Illuminate\Support\Carbon::parse($t)->locale('id')->translatedFormat('d M');
  // Satu slot lebih di kanan untuk "Besok": hari nyata di slot 0..n-1, perkiraan di slot n.
  $x = fn (int $j) => $n > 0 ? 100 * $j / $n : 50;
  $y = fn (float $v) => 100 - 100 * $v / $yMaks;
  // Lengkung halus lewat titik-titiknya (Catmull-Rom ke Bezier kubik); titik kendali ditahan di dalam bidang 0-100.
  $lengkung = function (array $p): string {
      $d = sprintf('M%.2f %.2f', $p[0][0], $p[0][1]);
      for ($i = 0; $i < count($p) - 1; $i++) {
          $a = $p[max($i - 1, 0)]; $b = $p[$i]; $c = $p[$i + 1]; $e = $p[min($i + 2, count($p) - 1)];
          $y1 = min(100, max(0, $b[1] + ($c[1] - $a[1]) / 6)); $y2 = min(100, max(0, $c[1] - ($e[1] - $b[1]) / 6));
          $d .= sprintf(' C%.2f %.2f %.2f %.2f %.2f %.2f', $b[0] + ($c[0] - $a[0]) / 6, $y1, $c[0] - ($e[0] - $b[0]) / 6, $y2, $c[0], $c[1]);
      }
      return $d;
  };
  $kunciLevel = fn (array $t) => $t['level']?->value ?? 'kosong';
  $ke = [];
  foreach ($tren as $i => $t) {
      $k = $kunciLevel($t); $ke[$k] = ($ke[$k] ?? -1) + 1;
      $tren[$i]['warna'] = $rona[$k][$ke[$k] % 3]; $tren[$i]['putus'] = $ke[$k] >= 3;
  }
  // Bahan tooltip: nilai dan level tiap topik per hari.
  $dataTip = ['tanggal' => array_map($tgl, $tanggal), 'nama' => $namaLevel, 'topik' => array_map(fn ($t) => [
      'kode' => $t['kode'], 'label' => $t['label'], 'warna' => $t['warna'],
      'nilai' => array_values($t['hari']), 'level' => array_values($t['level_hari']), 'besok' => $t['besok'],
  ], $tren)];
@endphp
<div class="rk-tt-kepala">
  <h2 id="rk-grafik-judul" class="rk-tt-judul" title="Tinggi garis = postingan per hari · warna = level sentimen (dari engagement)">Tren topik 7 hari</h2>
  @if ($tren !== [])
    {{-- Arah hari ini lawan kemarin; berganti mengikuti topik yang dipilih (data-status di tiap baris daftar topik). --}}
    <span class="rk-tt-st {{ $statusSemua['kelas'] }}" data-tt-st data-semua-label="{{ $statusSemua['label'] }}" data-semua-kelas="{{ $statusSemua['kelas'] }}" data-semua-alasan="{{ $statusSemua['alasan'] }}">{{ $statusSemua['label'] }}</span>
    <span class="rk-tt-alasan" data-tt-alasan>{{ $statusSemua['alasan'] }}</span>
    <label class="fd-sr" for="rk-tt-pilih">Pilih topik</label>
    <select id="rk-tt-pilih" class="rk-tt-pilih">
      <option value="">Semua topik</option>
      @foreach ($tren as $t)<option value="{{ $t['kode'] }}">{{ $t['label'] }} · {{ $t['level']?->label() ?? 'belum ada sentimen' }}</option>@endforeach
    </select>
  @endif
</div>
@if ($tren === [])
  <p class="rk-tt-kosong">Belum ada postingan bertopik dalam 7 hari terakhir.</p>
@else
<div class="rk-tt" data-rk-tt="{{ json_encode($dataTip) }}">
  <div class="rk-tt-badan">
    <ol class="rk-tt-topik" aria-label="Topik yang sedang tren, level tertinggi di atas">
      @foreach ($tren as $t)
        <li>
          <button type="button" class="rk-tt-baris" data-topik="{{ $t['kode'] }}" aria-pressed="false" style="--w:{{ $t['warna'] }}" title="Lihat tren {{ $t['label'] }}" data-status="{{ $t['status']['label'] }}" data-kelas="{{ $t['status']['kelas'] }}" data-alasan="{{ $t['status']['alasan'] }}" data-besok="{{ $t['besok'] }}">
            @include('partials.ikon-level', ['ilKode' => $kunciLevel($t), 'ilU' => 16, 'ilWarna' => $t['warna'], 'ilLabel' => null])
            <b>{{ $t['label'] }}<span class="fd-sr"> · level {{ $t['level']?->label() ?? 'belum ada sentimen' }}</span></b>
            <strong class="rk-tt-n">{{ number_format($t['total'], 0, ',', '.') }}<span class="fd-sr"> postingan</span></strong>
          </button>
        </li>
      @endforeach
    </ol>
    <div class="rk-tt-bidang">
      <div class="rk-tt-y" style="width:{{ strlen($angka($yMaks)) }}ch" aria-hidden="true">
        @for ($k = 4; $k >= 0; $k--)<span style="top:{{ (4 - $k) * 25 }}%">{{ $angka($k * $langkah) }}</span>@endfor
      </div>
      <div class="rk-tt-plot">
        {{-- REV-10 (QC 9 Des): bidang Besok diberi nama supaya tidak dikira data nyata; tegak karena bidangnya sempit. Garis grafik di atasnya. --}}
        <span class="rk-tt-zona" style="left:{{ round($x($n - 1), 2) }}%;width:{{ round(100 - $x($n - 1), 2) }}%" aria-hidden="true">Perkiraan</span>
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="Grafik garis jumlah postingan per hari untuk tiap topik, 7 hari terakhir dan perkiraan besok">
          <defs>
            @foreach ($tren as $i => $t)
              <linearGradient id="rk-tt-g-{{ $i }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $t['warna'] }}" stop-opacity=".3"/><stop offset="1" stop-color="{{ $t['warna'] }}" stop-opacity="0"/></linearGradient>
            @endforeach
          </defs>
          {{-- Slot "Besok": bidang biru muda di kanan garis putus-putus hari ini. --}}
          <rect x="{{ round($x($n - 1), 2) }}" y="0" width="{{ round(100 - $x($n - 1), 2) }}" height="100" fill="rgba(30,94,255,.06)"/>
          @for ($k = 0; $k <= 4; $k++)<line class="rk-tt-grid{{ $k === 4 ? ' is-dasar' : '' }}" x1="0" x2="100" y1="{{ $k * 25 }}" y2="{{ $k * 25 }}" vector-effect="non-scaling-stroke"/>@endfor
          <line class="rk-tt-hariini" x1="{{ round($x($n - 1), 2) }}" x2="{{ round($x($n - 1), 2) }}" y1="0" y2="100" vector-effect="non-scaling-stroke"/>
          @foreach ($tren as $i => $t)
            @php
              $p = []; foreach (array_values($t['hari']) as $j => $v) { $p[] = [$x($j), $y((float) $v)]; }
              $d = $lengkung($p);
            @endphp
            <g class="rk-tt-g{{ $t['putus'] ? ' is-putus' : '' }}" data-topik="{{ $t['kode'] }}" style="--w:{{ $t['warna'] }}">
              <path class="rk-tt-area" d="{{ $d }} L{{ round($x($n - 1), 2) }} 100 L0 100 Z" fill="url(#rk-tt-g-{{ $i }})"/>
              <path class="rk-tt-garis" d="{{ $d }}" vector-effect="non-scaling-stroke"/>
              <path class="rk-tt-garis rk-tt-ramalan" d="M{{ round(end($p)[0], 2) }} {{ round(end($p)[1], 2) }} L100 {{ round($y((float) $t['besok']), 2) }}" vector-effect="non-scaling-stroke"/>
            </g>
          @endforeach
        </svg>
        {{-- Titik tiap hari untuk topik terpilih: warnanya level alert hari itu (bukan banyaknya postingan). --}}
        @foreach ($tren as $t)
          @foreach (array_values($t['hari']) as $j => $v)
            @php $lv = array_values($t['level_hari'])[$j] ?? null; @endphp
            <span class="rk-tt-titik" data-topik="{{ $t['kode'] }}" style="left:{{ round($x($j), 2) }}%;top:{{ round($y((float) $v), 2) }}%;--l:{{ $rona[$lv ?? 'kosong'][0] }}" hidden></span>
          @endforeach
        @endforeach
        @foreach ($tren as $t)
          @php $nilai = array_values($t['hari']); $puncak = (int) array_search(max($nilai), $nilai); @endphp
          <span class="rk-tt-puncak" data-topik="{{ $t['kode'] }}" style="left:{{ round($x($puncak), 2) }}%;top:{{ round($y((float) $nilai[$puncak]), 2) }}%;--w:{{ $t['warna'] }};--l:{{ $rona[array_values($t['level_hari'])[$puncak] ?? 'kosong'][0] }}" hidden><b>{{ $nilai[$puncak] }}</b></span>
        @endforeach
        {{-- Angka perkiraan besok, hanya untuk topik yang dipilih atau disorot; di bawah titik bila garisnya turun, di atas bila naik, selalu di dalam bidang. --}}
        @foreach ($tren as $t)
          @php
            $kiniT = (int) end($t['hari']); $yR = $y((float) $t['besok']);
            $diBawah = $yR > 80 ? false : ($t['besok'] < $kiniT || $yR < 14);
          @endphp
          <span class="rk-tt-ramal{{ $diBawah ? ' is-bawah' : '' }}" data-ramal="{{ $t['kode'] }}" style="left:100%;top:{{ round($yR, 2) }}%;--w:{{ $t['warna'] }}">~{{ $t['besok'] }}</span>
        @endforeach
        <i class="rk-tt-pandu" hidden></i>
        <div class="rk-tt-tip" hidden></div>
      </div>
      <div class="rk-tt-x" aria-hidden="true">
        @foreach ($tanggal as $j => $hari)<span style="left:{{ round($x($j), 2) }}%">{{ $j === $n - 1 ? 'Hari ini' : $tgl($hari) }}</span>@endforeach
        <span style="left:100%">Besok</span>
      </div>
    </div>
  </div>

  <div class="rk-tt-rinci" hidden>
    <h3 class="rk-tt-h3">Berita yang sedang tren</h3>
    @foreach ($tren as $t)
      <div class="rk-tt-panel" data-topik="{{ $t['kode'] }}" hidden>
        @php $ringkasLevel = collect($namaLevel)->filter(fn ($l, $k) => ($t['per_level'][$k] ?? 0) > 0)->map(fn ($l, $k) => $t['per_level'][$k].' '.$l)->implode(' · '); @endphp
        @if ($ringkasLevel !== '')<p class="rk-tt-alert">Sentimen: {{ $ringkasLevel }}</p>@endif
        @if ($t['berita'] === [])
          <p class="rk-tt-kosong">Belum ada postingan untuk topik ini.</p>
        @else
          <ol class="rk-tt-daftar">
            @foreach ($t['berita'] as $b)
              <li><span class="rk-tt-plat">{{ $b['platform'] }}</span><span class="rk-tt-teks">{{ $b['teks'] }}</span>@if ($b['tautan'])<a href="{{ $b['tautan'] }}" target="_blank" rel="noopener">Buka</a>@endif</li>
            @endforeach
          </ol>
        @endif
      </div>
    @endforeach
  </div>
</div>
<script>
  document.querySelectorAll('[data-rk-tt]').forEach(function (kartu) {
    var data = JSON.parse(kartu.dataset.rkTt);
    var pilih = document.getElementById('rk-tt-pilih');
    var plot = kartu.querySelector('.rk-tt-plot'), tip = kartu.querySelector('.rk-tt-tip'), pandu = kartu.querySelector('.rk-tt-pandu');
    var pil = document.querySelector('[data-tt-st]'), alasan = document.querySelector('[data-tt-alasan]');
    // Pil arah dan alasannya: topik terpilih memakai data di barisnya, "Semua topik" kembali ke jumlah seluruh topik.
    function status(kode) {
      var baris = kode === '' ? null : kartu.querySelector('.rk-tt-baris[data-topik="' + kode + '"]');
      var d = baris ? { label: baris.dataset.status, kelas: baris.dataset.kelas, alasan: baris.dataset.alasan } : { label: pil.dataset.semuaLabel, kelas: pil.dataset.semuaKelas, alasan: pil.dataset.semuaAlasan };
      pil.className = 'rk-tt-st ' + d.kelas; pil.textContent = d.label; alasan.textContent = d.alasan;
    }
    function atur() {
      var kode = pilih.value;
      kartu.classList.toggle('is-satu', kode !== '');
      kartu.querySelector('.rk-tt-rinci').hidden = kode === '';
      kartu.querySelectorAll('[data-topik]').forEach(function (e) {
        var aktif = e.dataset.topik === kode;
        if (e.classList.contains('rk-tt-g')) { e.classList.toggle('is-aktif', aktif); if (aktif) { e.parentNode.appendChild(e); } }
        else if (e.classList.contains('rk-tt-baris')) { e.classList.toggle('is-aktif', aktif); e.setAttribute('aria-pressed', aktif ? 'true' : 'false'); }
        else { e.hidden = !aktif; }
      });
      kartu.querySelectorAll('.rk-tt-ramal').forEach(function (e) { e.classList.toggle('is-aktif', e.dataset.ramal === kode); });
      status(kode);
    }
    function sorot(kode) {
      kartu.querySelectorAll('.rk-tt-g').forEach(function (g) { g.classList.toggle('is-sorot', g.dataset.topik === kode); });
      kartu.querySelectorAll('.rk-tt-ramal').forEach(function (e) { e.classList.toggle('is-sorot', e.dataset.ramal === kode); });
    }
    pilih.addEventListener('change', atur);
    kartu.querySelectorAll('.rk-tt-baris').forEach(function (b) {
      // Klik topik yang sedang dipilih = kembali ke semua topik.
      b.addEventListener('click', function () { pilih.value = pilih.value === b.dataset.topik ? '' : b.dataset.topik; atur(); });
      b.addEventListener('mouseenter', function () { sorot(b.dataset.topik); });
      b.addEventListener('mouseleave', function () { sorot(null); });
    });
    // Tooltip: slot terdekat dari kursor (hari nyata, lalu "Besok" di ujung kanan); satu topik = nilainya dan level hari itu,
    // semua topik = lima teratas hari itu. Slot Besok menampilkan perkiraan, bukan data nyata.
    function baris(warna, nama, nilai) {
      var p = document.createElement('p'), i = document.createElement('i'), s = document.createElement('span'), b = document.createElement('b');
      i.style.background = warna; s.textContent = nama; b.textContent = nilai; p.append(i, s, b);
      return p;
    }
    plot.addEventListener('mousemove', function (ev) {
      var kotak = plot.getBoundingClientRect(), n = data.tanggal.length, slot = n + 1;
      if (kotak.width <= 0) { return; }
      var j = Math.max(0, Math.min(slot - 1, Math.round((ev.clientX - kotak.left) / kotak.width * (slot - 1))));
      var besok = j === n, kiri = j / (slot - 1) * 100, kode = pilih.value;
      var judul = document.createElement('strong'); judul.textContent = besok ? 'Perkiraan besok' : data.tanggal[j];
      var isi = [judul];
      var nilaiDi = function (t) { return besok ? t.besok : t.nilai[j]; };
      data.topik.filter(function (t) { return kode === '' ? nilaiDi(t) > 0 : t.kode === kode; })
        .sort(function (a, b) { return nilaiDi(b) - nilaiDi(a); }).slice(0, 5)
        .forEach(function (t) { isi.push(baris(t.warna, t.label, besok ? '~' + t.besok : t.nilai[j])); });
      if (besok) {
        var perkiraan = document.createElement('small'); perkiraan.textContent = isi.length === 1 ? 'Tidak ada postingan diperkirakan' : 'Perkiraan sehari penuh dari arah dua hari terakhir'; isi.push(perkiraan);
      } else if (kode !== '') {
        var lv = (data.topik.filter(function (t) { return t.kode === kode; })[0] || {}).level || [];
        var ket = document.createElement('small'); ket.textContent = 'Level hari itu: ' + (data.nama[lv[j] || 'kosong'] || '').toLowerCase(); isi.push(ket);
      } else if (isi.length === 1) {
        var kosong = document.createElement('small'); kosong.textContent = 'Tidak ada postingan'; isi.push(kosong);
      }
      tip.replaceChildren.apply(tip, isi);
      tip.classList.toggle('is-kiri', kiri > 55);
      tip.style.left = pandu.style.left = kiri + '%';
      tip.hidden = pandu.hidden = false;
    });
    plot.addEventListener('mouseleave', function () { tip.hidden = pandu.hidden = true; });
    // Daftar topik hanya menampilkan baris utuh: tingginya dipangkas ke kelipatan baris, sisanya digulir (snap) dengan pudar di dasar.
    var daftar = kartu.querySelector('.rk-tt-topik');
    function tandaiLanjut() { daftar.classList.toggle('is-lanjut', daftar.scrollTop + daftar.clientHeight < daftar.scrollHeight - 2); }
    function pasDaftar() {
      daftar.style.height = '';
      var sedia = daftar.getBoundingClientRect().height, jarak = parseFloat(getComputedStyle(daftar).rowGap) || 0, pakai = 0, n = 0;
      for (var li of daftar.children) { var h = li.getBoundingClientRect().height + (n ? jarak : 0); if (pakai + h > sedia) { break; } pakai += h; n++; }
      if (n > 0 && n < daftar.children.length) { daftar.style.height = Math.ceil(pakai) + 'px'; }
      tandaiLanjut();
    }
    daftar.addEventListener('scroll', tandaiLanjut);
    if (window.ResizeObserver) { new ResizeObserver(pasDaftar).observe(kartu.querySelector('.rk-tt-badan')); } else { pasDaftar(); }
  });
</script>
@endif
