{{-- Kurva siklus viral satu alert: skor tercatat (garis halus), kurva lonceng model (naik, puncak, mereda), ambang level,
     dan penanda peristiwa. Masukan: $grafik dari LacakLevel::grafik(); $gelap untuk panel navy; $tanpaCerita bila kalimat
     bacaan dirender pemanggil. Dipakai /ringkasan dan /keputusan. $gjLevel (kritis|tinggi|sedang|rendah) mewarnai garis tercatat menurut level (tanpa itu biru). Grafik gabungan (LacakLevel::gabungan()) membawa skala
     sendiri: $grafik['dasar'], ['maks'], ['satuan'], ['label'], ['jam_depan']; tanpa itu skalanya 0–100%.
     $gjLebar/$gjTinggi (bawaan 760×286) mengecilkan kanvas untuk kartu sempit supaya hurufnya tidak ikut mengecil. $gjRegang (bool) membuat SVG mengisi kotak pemanggil (lebar dan tinggi bebas); huruf dan titik dijaga ukurannya oleh skrip di bawah. --}}
@php
  $C = \Illuminate\Support\Carbon::class;
  $gelap = $gelap ?? false;
  $gjRegang = $gjRegang ?? false;
  $garis = $gelap ? '#FFFFFF' : (['kritis' => '#DC2626', 'tinggi' => '#EA580C', 'sedang' => '#EAB308', 'rendah' => '#16A34A'][$gjLevel ?? ''] ?? '#2563EB');
  $titik = $grafik['titik'];
  $p = $grafik['prakiraan'];
  $lon = $grafik['lonceng'] ?? null;
  $penanda = $grafik['penanda'] ?? [];
  [$dasar, $maks, $sat] = [(float) ($grafik['dasar'] ?? 0), (float) ($grafik['maks'] ?? 100), $grafik['satuan'] ?? '%'];
  $waktuG = fn ($t) => (is_int($t) ? $C::createFromTimestamp($t) : $C::parse($t))->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i');
  $w = $gelap
      ? ['tinta' => '#FFFFFF', 'redup' => '#B6C2DB', 'kisi' => '#FFFFFF', 'model' => '#F9A8D4', 'tanda' => '#93C5FD', 'level' => ['sedang' => '#FACC15', 'tinggi' => '#FB923C', 'kritis' => '#FCA5A5']]
      : ['tinta' => '#0F172A', 'redup' => '#64748B', 'kisi' => '#64748B', 'model' => '#7C3AED', 'tanda' => '#1D4ED8', 'level' => ['sedang' => '#A16207', 'tinggi' => '#C2410C', 'kritis' => '#B91C1C']];
@endphp
@if ($titik->count() >= 2)
  @php
    $akhir = $titik->last();
    $t = fn ($x) => $C::parse($x->pada)->timestamp;
    $akhirTitikT = $t($akhir);
    $jamDepan = ! $lon && $p && ($p['per_jam'] > 0 || (isset($grafik['jam_depan']) && $p['per_jam'] < 0)) ? ($grafik['jam_depan'] ?? $p['jam'] ?? 6) : 0;
    // Sumbu waktu mengikuti jejak skor; peristiwa sebelum titik pertama tidak ikut supaya kurva tidak terdesak.
    $awalT = $t($titik->first());
    $penanda = array_values(array_filter($penanda, fn ($m) => $m['pada']->timestamp >= $awalT));
    $waktuPenanda = array_map(fn ($m) => $m['pada']->timestamp, $penanda);
    // Kurva model digambar sampai 2,5 simpangan setelah puncak, paling jauh 72 jam dari titik terakhir.
    $akhirT = max($awalT + 3600, $akhirTitikT + $jamDepan * 3600, $lon ? min($lon['puncak_t'] + (int) ($lon['sigma_jam'] * 2.5 * 3600), $akhirTitikT + 72 * 3600) : 0, ...($waktuPenanda ?: [0]));
    $akhirT = max($akhirT, $akhirTitikT + (int) (($akhirT - $awalT) * 0.06));
    [$gjL, $gjT] = [(int) ($gjLebar ?? 760), (int) ($gjTinggi ?? 286)];
    // Putusan (memanas, mereda) dibaca dari perubahan 24 jam terakhir: jendela itu ditandai bila jejaknya lebih panjang dari 24 jam.
    $lalu24T = $akhirTitikT - 86400;
    $adaJendela = $lalu24T > $awalT;
    // Ruang atas 56 px untuk label peristiwa, puncak model, dan penanda 24 jam; tanpa itu cukup 40 px untuk dua label titik bersusun.
    [$kiri, $kanan, $atas, $bawah] = [14, $gjL - 70, $penanda || $lon || $adaJendela ? 56 : 40, $gjT - 54];
    $x = fn (int $waktu) => round($kiri + ($waktu - $awalT) / ($akhirT - $awalT) * ($kanan - $kiri), 1);
    $y = fn (float $s) => round($bawah - (min($maks, max($dasar, $s)) - $dasar) / ($maks - $dasar) * ($bawah - $atas), 1);
    $model = fn (int $waktu) => $lon ? min(100.0, exp($lon['a'] + $lon['b'] * ($j = ($waktu - $lon['awal']) / 3600) + $lon['c'] * $j * $j)) : 0.0;

    // Garis tercatat dihaluskan (Catmull-Rom ke Bezier); titik kendali dijepit supaya tidak keluar bidang.
    $pt = $titik->map(fn ($k) => [$x($t($k)), $y((float) $k->skor)])->all();
    $jepit = fn (float $v) => round(min($bawah, max($atas, $v)), 1);
    $jalur = 'M'.$pt[0][0].','.$pt[0][1];
    for ($i = 0; $i < count($pt) - 1; $i++) {
        [$a0, $a1, $a2, $a3] = [$pt[max(0, $i - 1)], $pt[$i], $pt[$i + 1], $pt[min(count($pt) - 1, $i + 2)]];
        $jalur .= ' C'.round($a1[0] + ($a2[0] - $a0[0]) / 6, 1).','.$jepit($a1[1] + ($a2[1] - $a0[1]) / 6).' '.round($a2[0] - ($a3[0] - $a1[0]) / 6, 1).','.$jepit($a2[1] - ($a3[1] - $a1[1]) / 6).' '.$a2[0].','.$a2[1];
    }
    $kurva = $lon ? collect(range(0, 60))->map(fn ($i) => [$x($w0 = $awalT + (int) (($akhirT - $awalT) * $i / 60)), $y($model($w0))]) : collect();
    $skorDepan = min($maks, max(0, (float) $akhir->skor + ($p['per_jam'] ?? 0) * $jamDepan));
    $fase = $lon ? array_filter([['Muncul', -2], ['Naik', -1], ['Puncak', 0], ['Mereda', 1.2]], fn ($f) => ($ft = $lon['puncak_t'] + (int) ($f[1] * $lon['sigma_jam'] * 3600)) > $awalT && $ft < $akhirT) : [];
    $id = 'gj'.substr(md5((string) $akhirTitikT.$awalT), 0, 6);
    // Label "sekarang", "sekitar", dan "24 jam lalu" tidak pernah bertumpuk, terpotong, atau menimpa garis, apa pun bentuk kurvanya.
    $nf = fn (float $n) => number_format($n, 0, ',', '.');
    [$kiniX, $kiniY] = [$x($akhirTitikT), $y((float) $akhir->skor)];
    [$depanX, $depanY] = [$x($akhirTitikT + $jamDepan * 3600), $y($skorDepan)];
    [$teksKini, $teksDepan] = [$nf((float) $akhir->skor).$sat.' sekarang', 'sekitar '.$nf($skorDepan).$sat];
    // Nilai 24 jam lalu dibaca dari garisnya (di antara dua titik pengapit) supaya penandanya menempel di garis.
    [$laluX, $laluY, $teksLalu] = [0, 0, ''];
    if ($adaJendela) {
        $sblm = $titik->last(fn ($k) => $t($k) <= $lalu24T);
        $ssdh = $titik->first(fn ($k) => $t($k) > $lalu24T) ?? $sblm;
        $lalu24 = (float) $sblm->skor + ((float) $ssdh->skor - (float) $sblm->skor) * ($t($ssdh) > $t($sblm) ? ($lalu24T - $t($sblm)) / ($t($ssdh) - $t($sblm)) : 0);
        [$laluX, $laluY, $teksLalu] = [$x($lalu24T), $y($lalu24), '24 jam lalu: '.$nf((float) ($grafik['lalu'] ?? $lalu24)).$sat];
    }
    // Grafik gabungan tidak punya garis ambang: angka tertinggi dan dasar sumbu ditulis di tepi kanan sebagai skala.
    $puncakData = (float) $titik->max('skor');
    $skala = ($grafik['ambang'] ?? []) === [];
    $skalaPuncak = $skala && $bawah - $y($puncakData) >= 18;
    // Jejak yang sangat pendek hanya berupa garis tegak di tepi kiri: garis bantu mendatar membuat posisinya terbaca terhadap ambang.
    $sempit = $kiniX - $kiri < ($kanan - $kiri) * 0.12;

    // Penempatan label: tiap label mencoba beberapa posisi di sekitar titiknya dan memakai yang tidak menimpa garis mana pun
    // maupun label lain, dijepit ke dalam kanvas. Lebar huruf ditaksir 7 px per karakter (tebal, 12 px), sengaja berlebih.
    $contoh = [[$kiniX, $kiniY], [$depanX, $depanY], [$laluX, $laluY]];
    $ruas = function (array $a, array $b) use (&$contoh) {
        $n = max(1, (int) ceil(max(abs($b[0] - $a[0]), abs($b[1] - $a[1])) / 4));
        for ($i = 0; $i <= $n; $i++) {
            $contoh[] = [$a[0] + ($b[0] - $a[0]) * $i / $n, $a[1] + ($b[1] - $a[1]) * $i / $n];
        }
    };
    for ($i = 0; $i < count($pt) - 1; $i++) { $ruas($pt[$i], $pt[$i + 1]); }
    for ($i = 0; $i < $kurva->count() - 1; $i++) { $ruas($kurva[$i], $kurva[$i + 1]); }
    $jamDepan > 0 ? $ruas([$kiniX, $kiniY], [$depanX, $depanY]) : null;
    $sempit ? $ruas([$kiniX, $kiniY], [$kanan, $kiniY]) : null;
    $adaJendela ? $ruas([$laluX, $atas - 8], [$laluX, $bawah]) : null;
    // Yang sudah punya tempat tetap: tanggal sumbu, label ambang dan skala di tepi kanan, label peristiwa, puncak model, nama fase.
    $terpakai = [[$kiri, $bawah + 32, $kiri + 84, $bawah + 48], [$kanan - 84, $bawah + 32, $kanan, $bawah + 48]];
    foreach ($grafik['ambang'] ?? [] as $batas) { $terpakai[] = [$kanan + 6, $y($batas) - 9, $gjL, $y($batas) + 9]; }
    $skala ? $terpakai[] = [$kanan + 6, $bawah - 9, $gjL, $bawah + 9] : null;
    $skalaPuncak ? $terpakai[] = [$kanan + 6, $y($puncakData) - 9, $gjL, $y($puncakData) + 9] : null;
    $kotakTeks = fn (float $tx, float $ty, string $jangkar, float $lebar) => [$tx - ($jangkar === 'end' ? $lebar : ($jangkar === 'middle' ? $lebar / 2 : 0)) - 3, $ty - 12, $tx + ($jangkar === 'start' ? $lebar : ($jangkar === 'middle' ? $lebar / 2 : 0)) + 3, $ty + 5];
    foreach ($penanda as $i => $m) {
        $px = $x($m['pada']->timestamp);
        $ruas([$px, 14 + ($i % 3) * 13], [$px, $bawah]);
        $terpakai[] = $kotakTeks($px, 11 + ($i % 3) * 13, $px > $kanan - 130 ? 'end' : ($px < 120 ? 'start' : 'middle'), mb_strlen($m['label']) * 6.5);
    }
    if ($lon && $lon['puncak_t'] > $awalT && $lon['puncak_t'] < $akhirT) {
        $px = $x($lon['puncak_t']);
        $ruas([$px, $y($lon['puncak'])], [$px, $bawah]);
        $terpakai[] = $kotakTeks($px, max(12, $y($lon['puncak']) - 10), $px > $kanan - 90 ? 'end' : 'middle', 14 * 6.5);
    }
    foreach ($fase as [, $geser]) { $terpakai[] = $kotakTeks($x($lon['puncak_t'] + (int) ($geser * $lon['sigma_jam'] * 3600)), $bawah + 20, 'middle', 60); }
    $taruh = function (string $teks, array $calon) use (&$terpakai, &$contoh, $gjL, $gjT, $kotakTeks) {
        $lebar = mb_strlen($teks) * 7;
        $terbaik = null;
        foreach ($calon as [$cx, $cy, $jangkar]) {
            $x1 = min(max($cx - ($jangkar === 'end' ? $lebar : ($jangkar === 'middle' ? $lebar / 2 : 0)), 2), max(2, $gjL - 2 - $lebar));
            $cy = min(max($cy, 12), $gjT - 26);
            $k = $kotakTeks($x1, $cy, 'start', $lebar);
            $biaya = 1000 * count(array_filter($terpakai, fn ($u) => $u[0] < $k[2] && $k[0] < $u[2] && $u[1] < $k[3] && $k[1] < $u[3]))
                + count(array_filter($contoh, fn ($c) => $c[0] > $k[0] && $c[0] < $k[2] && $c[1] > $k[1] && $c[1] < $k[3]));
            if ($terbaik === null || $biaya < $terbaik[0]) {
                $terbaik = [$biaya, $k, [round($x1 + ($jangkar === 'end' ? $lebar : ($jangkar === 'middle' ? $lebar / 2 : 0)), 1), round($cy, 1), $jangkar]];
            }
            if ($biaya === 0) {
                break;
            }
        }
        $terpakai[] = $terbaik[1];

        return $terbaik[2];
    };
    // Tanpa garis prakiraan, sisi kanan titik terakhir kosong: label "sekarang" paling enak dibaca di sana.
    $kananDulu = $jamDepan > 0 ? [] : [[$kiniX + 12, $kiniY + 4, 'start']];
    $labelKini = $taruh($teksKini, [...$kananDulu,
        [$kiniX - 12, $kiniY - 12, 'end'], [$kiniX - 12, $kiniY + 22, 'end'], [$kiniX + 12, $kiniY - 12, 'start'], [$kiniX + 12, $kiniY + 22, 'start'],
        [$kiniX, $kiniY - 20, 'middle'], [$kiniX, $kiniY + 30, 'middle'], [$kiniX - 12, $kiniY - 32, 'end'], [$kiniX - 12, $kiniY + 42, 'end'], [$kiniX + 12, $kiniY - 32, 'start']]);
    $bawahDulu = $skorDepan < (float) $akhir->skor ? [20, -10, 36, -26] : [-10, 20, -26, 36];
    $labelDepan = $taruh($teksDepan, array_map(fn (int $geser) => [$depanX, $depanY + $geser, 'end'], $bawahDulu));
    $labelLalu = $adaJendela ? $taruh($teksLalu, [[$laluX, 12, 'middle'], [$laluX + 4, 12, 'start'], [$laluX - 4, 12, 'end'], [$laluX, 26, 'middle'], [$laluX + 4, 26, 'start'], [$laluX - 4, 26, 'end'], [$laluX, 40, 'middle']]) : null;
    $halo = $gelap ? '#0B1F4D' : '#FFFFFF';
    // Bahan keterangan saat kursor diarahkan: [x, y, waktu, bacaan] tiap titik tercatat, ditambah ujung garis perkiraan.
    $gjTitik = $titik->map(fn ($k) => [$x($t($k)), $y((float) $k->skor), $waktuG($k->pada), ($grafik['label'] ?? 'Skor tercatat').': '.$nf((float) $k->skor).$sat.(isset($k->level) ? ' · level '.ucfirst((string) $k->level) : '')])->all();
    $jamDepan > 0 ? $gjTitik[] = [$depanX, $depanY, $waktuG($akhirTitikT + $jamDepan * 3600), 'Perkiraan: sekitar '.$nf($skorDepan).$sat] : null;
  @endphp
  <svg class="gj{{ $gjRegang ? ' is-regang' : '' }}" viewBox="0 0 {{ $gjL }} {{ $gjT }}" role="img" style="width:100%;height:auto;display:block;--gj-rasio:{{ round($gjT / $gjL, 4) }};--gj-t:{{ $gjT }}px" data-gj-titik='@json($gjTitik)'
    aria-label="{{ $grafik['label'] ?? 'Skor Potensi Viral' }} dari {{ number_format($titik->first()->skor, 0, ',', '.') }}{{ $sat }} pada {{ $waktuG($titik->first()->pada) }} menjadi {{ number_format($akhir->skor, 0, ',', '.') }}{{ $sat }} pada {{ $waktuG($akhir->pada) }}{{ $lon ? ', perkiraan puncak sekitar '.number_format($lon['puncak'], 0, ',', '.').'% pada '.$waktuG($lon['puncak_t']) : ($jamDepan > 0 ? ', perkiraan '.number_format($skorDepan, 0, ',', '.').$sat.' dalam '.$jamDepan.' jam' : '') }}">
    <defs><linearGradient id="{{ $id }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $w['model'] }}" stop-opacity=".34"/><stop offset="1" stop-color="{{ $w['model'] }}" stop-opacity="0"/></linearGradient><linearGradient id="{{ $id }}a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $garis }}" stop-opacity=".3"/><stop offset="1" stop-color="{{ $garis }}" stop-opacity="0"/></linearGradient></defs>
    <line x1="{{ $kiri }}" y1="{{ $bawah }}" x2="{{ $kanan }}" y2="{{ $bawah }}" stroke="{{ $w['kisi'] }}" stroke-opacity=".35"/>
    @foreach ($grafik['ambang'] as $nama => $batas)
      <line x1="{{ $kiri }}" y1="{{ $y($batas) }}" x2="{{ $kanan }}" y2="{{ $y($batas) }}" stroke="{{ $w['level'][$nama] }}" stroke-opacity=".55" stroke-dasharray="2 5"/>
      <text x="{{ $kanan + 8 }}" y="{{ $y($batas) + 4 }}" font-size="11" font-weight="700" fill="{{ $w['level'][$nama] }}">{{ ucfirst($nama) }} {{ $batas }}</text>
    @endforeach
    @if ($adaJendela)
      <rect x="{{ $laluX }}" y="{{ $atas - 8 }}" width="{{ max(0, $kiniX - $laluX) }}" height="{{ $bawah - $atas + 8 }}" fill="{{ $w['tinta'] }}" fill-opacity=".07"/>
      <line x1="{{ $laluX }}" y1="{{ $atas - 8 }}" x2="{{ $laluX }}" y2="{{ $bawah }}" stroke="{{ $w['redup'] }}" stroke-opacity=".8" stroke-dasharray="3 4"/>
    @endif
    @if ($skala)
      <text x="{{ $kanan + 8 }}" y="{{ $bawah + 4 }}" font-size="11" font-weight="700" fill="{{ $w['redup'] }}">{{ $nf($dasar) }}</text>
      @if ($skalaPuncak)
        <line x1="{{ $kiri }}" y1="{{ $y($puncakData) }}" x2="{{ $kanan }}" y2="{{ $y($puncakData) }}" stroke="{{ $w['kisi'] }}" stroke-opacity=".35" stroke-dasharray="2 5"/>
        <text x="{{ $kanan + 8 }}" y="{{ $y($puncakData) + 4 }}" font-size="11" font-weight="700" fill="{{ $w['redup'] }}">{{ $nf($puncakData) }}</text>
      @endif
    @endif
    @if ($sempit)<line x1="{{ $kiniX }}" y1="{{ $kiniY }}" x2="{{ $kanan }}" y2="{{ $kiniY }}" stroke="{{ $w['tinta'] }}" stroke-opacity=".45" stroke-dasharray="4 5"/>@endif
    @if ($kurva->isNotEmpty())
      <path d="M{{ $kurva->map(fn ($k) => $k[0].','.$k[1])->implode(' L') }} L{{ $kanan }},{{ $bawah }} L{{ $kiri }},{{ $bawah }} Z" fill="url(#{{ $id }})"/>
      <polyline points="{{ $kurva->map(fn ($k) => $k[0].','.$k[1])->implode(' ') }}" fill="none" stroke="{{ $w['model'] }}" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="1 0"/>
      @if ($lon['puncak_t'] > $awalT && $lon['puncak_t'] < $akhirT)
        <line x1="{{ $x($lon['puncak_t']) }}" y1="{{ $y($lon['puncak']) }}" x2="{{ $x($lon['puncak_t']) }}" y2="{{ $bawah }}" stroke="{{ $w['model'] }}" stroke-opacity=".7" stroke-dasharray="3 4"/>
        <circle cx="{{ $x($lon['puncak_t']) }}" cy="{{ $y($lon['puncak']) }}" r="4" fill="{{ $w['model'] }}"/>
        <text x="{{ $x($lon['puncak_t']) }}" y="{{ max(12, $y($lon['puncak']) - 10) }}" font-size="11.5" font-weight="700" fill="{{ $w['model'] }}" text-anchor="{{ $x($lon['puncak_t']) > $kanan - 90 ? 'end' : 'middle' }}">Puncak ±{{ number_format($lon['puncak'], 0, ',', '.') }}%</text>
      @endif
    @endif
    @foreach ($penanda as $i => $m)
      <line x1="{{ $x($m['pada']->timestamp) }}" y1="{{ 14 + ($i % 3) * 13 }}" x2="{{ $x($m['pada']->timestamp) }}" y2="{{ $bawah }}" stroke="{{ $w['tanda'] }}" stroke-width="1.5" stroke-dasharray="2 3"/>
      <text x="{{ $x($m['pada']->timestamp) }}" y="{{ 11 + ($i % 3) * 13 }}" font-size="11" font-weight="700" fill="{{ $w['tanda'] }}" text-anchor="{{ $x($m['pada']->timestamp) > $kanan - 130 ? 'end' : ($x($m['pada']->timestamp) < 120 ? 'start' : 'middle') }}">{{ $m['label'] }}</text>
    @endforeach
    <line class="gj-kursor" x1="0" y1="{{ $atas - 8 }}" x2="0" y2="{{ $bawah }}" stroke="{{ $w['tinta'] }}" stroke-opacity=".5" style="display:none"/>
    @unless ($gelap)<path d="{{ $jalur }} L{{ $kiniX }},{{ $bawah }} L{{ $pt[0][0] }},{{ $bawah }} Z" fill="url(#{{ $id }}a)"/>@endunless
    <path d="{{ $jalur }}" fill="none" stroke="{{ $garis }}" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>
    @if ($jamDepan > 0)
      <line x1="{{ $x($akhirTitikT) }}" y1="{{ $y((float) $akhir->skor) }}" x2="{{ $x($akhirTitikT + $jamDepan * 3600) }}" y2="{{ $y($skorDepan) }}" stroke="{{ $w['model'] }}" stroke-width="2.5" stroke-dasharray="6 5" stroke-linecap="round"/>
      <circle cx="{{ $x($akhirTitikT + $jamDepan * 3600) }}" cy="{{ $y($skorDepan) }}" r="4" fill="{{ $w['model'] }}"/>
      @isset($grafik['jam_depan'])<text x="{{ $labelDepan[0] }}" y="{{ $labelDepan[1] }}" font-size="11.5" font-weight="700" fill="{{ $w['model'] }}" text-anchor="{{ $labelDepan[2] }}" paint-order="stroke" stroke="{{ $halo }}" stroke-width="4" stroke-linejoin="round">{{ $teksDepan }}</text>@endisset
    @endif
    @if ($adaJendela)
      <circle cx="{{ $laluX }}" cy="{{ $laluY }}" r="3.5" fill="{{ $halo }}" stroke="{{ $w['tinta'] }}" stroke-width="2"/>
      <text x="{{ $labelLalu[0] }}" y="{{ $labelLalu[1] }}" font-size="11.5" font-weight="700" fill="{{ $w['redup'] }}" text-anchor="{{ $labelLalu[2] }}" paint-order="stroke" stroke="{{ $halo }}" stroke-width="4" stroke-linejoin="round">{{ $teksLalu }}</text>
    @endif
    <circle cx="{{ $x($akhirTitikT) }}" cy="{{ $y((float) $akhir->skor) }}" r="9" fill="{{ $garis }}" fill-opacity=".18"/>
    <circle cx="{{ $x($akhirTitikT) }}" cy="{{ $y((float) $akhir->skor) }}" r="4.5" fill="{{ $halo }}" stroke="{{ $garis }}" stroke-width="3"/>
    <text x="{{ $labelKini[0] }}" y="{{ $labelKini[1] }}" font-size="12" font-weight="800" fill="{{ $w['tinta'] }}" text-anchor="{{ $labelKini[2] }}" paint-order="stroke" stroke="{{ $halo }}" stroke-width="4" stroke-linejoin="round">{{ $teksKini }}</text>
    @foreach ($fase as [$namaFase, $geser])
      <text x="{{ $x($lon['puncak_t'] + (int) ($geser * $lon['sigma_jam'] * 3600)) }}" y="{{ $bawah + 20 }}" font-size="10.5" font-weight="700" letter-spacing=".08em" fill="{{ $w['redup'] }}" text-anchor="middle">{{ mb_strtoupper($namaFase) }}</text>
    @endforeach
    <text x="{{ $kiri }}" y="{{ $bawah + 44 }}" font-size="11" fill="{{ $w['redup'] }}">{{ $waktuG($titik->first()->pada) }}</text>
    <text x="{{ $kanan }}" y="{{ $bawah + 44 }}" font-size="11" fill="{{ $w['redup'] }}" text-anchor="end">{{ $waktuG($akhirT) }}</text>
  </svg>
  <p class="gj-legenda" style="color:{{ $w['redup'] }}"><span><i style="background:{{ $garis }}"></i>{{ $grafik['label'] ?? 'Skor tercatat' }}</span><span><i style="background:{{ $w['model'] }}"></i>{{ $lon ? 'Perkiraan sistem'.(($grafik['lonceng_sebelum_tiket'] ?? false) ? ' bila tanpa penanganan' : '') : ($jamDepan > 0 ? (isset($grafik['jam_depan']) ? 'Bila '.$jamDepan.' jam terakhir terulang' : 'Perkiraan garis lurus') : 'Perkiraan: belum ada tanda naik') }}</span>@if ($penanda)<span><i style="background:{{ $w['tanda'] }}"></i>Peristiwa</span>@endif @if ($adaJendela)<span><i style="background:{{ $w['tinta'] }};opacity:.3;height:10px"></i>24 jam terakhir yang dinilai</span>@endif</p>
@else
  <p class="gj-kosong" style="color:{{ $w['redup'] }}">{{ $grafik['cerita'][0] ?? '' }}</p>
@endif
@if (! ($tanpaCerita ?? false) && $titik->count() >= 2)<ul class="gj-cerita">@foreach ($grafik['cerita'] ?? [] as $kalimat)<li>{{ $kalimat }}</li>@endforeach</ul>@endif
@once
<style>
  .gj-legenda { display:flex; flex-wrap:wrap; gap:var(--sp-2) var(--sp-5); margin:var(--sp-2) 0 0; font-size:var(--fs-13); }
  .gj-legenda i { display:inline-block; width:18px; height:3px; border-radius:var(--r-xs); margin-right:var(--sp-2); vertical-align:middle; }
  .gj-kosong { margin:0; padding:var(--sp-7) 0; font-size:var(--fs-16); line-height:var(--lh-isi); max-width:52ch; }
  .gj-cerita { margin:0; padding:var(--sp-3) var(--sp-4) var(--sp-3) var(--sp-7); border-radius:var(--r-md); background:var(--c-bg-2); font-size:var(--fs-14); line-height:var(--lh-isi); color:var(--c-ink); }
  .gj.is-regang :is(line, path, polyline) { vector-effect:non-scaling-stroke; }
  svg.gj[data-gj-titik] { cursor:crosshair; touch-action:pan-y; }
  .gj-tip { position:fixed; z-index:9999; pointer-events:none; padding:var(--sp-2) var(--sp-3); border-radius:var(--r-sm); background:var(--c-ink); color:#fff; font-size:var(--fs-13); line-height:var(--lh-isi); white-space:nowrap; box-shadow:var(--sh-1); }
  .gj-tip b { display:block; font-size:var(--fs-12); font-weight:var(--fw-label); opacity:.75; }
  .gj-tip-titik { position:fixed; z-index:9998; pointer-events:none; width:12px; height:12px; margin:calc(var(--sp-2) * -1) 0 0 calc(var(--sp-2) * -1); border-radius:50%; background:#fff; border:3px solid var(--c-ink); box-sizing:border-box; }
</style>
<script>
// Grafik regang mengisi kotaknya (lebar dan tinggi bebas); huruf dan titik dikembalikan ke ukuran aslinya supaya tidak gepeng.
document.querySelectorAll('svg.gj.is-regang').forEach(function (s) {
  var vb = s.viewBox.baseVal;
  s.setAttribute('preserveAspectRatio', 'none');
  function atur() {
    var r = s.getBoundingClientRect();
    if (!r.width || !r.height) return;
    var kx = vb.width / r.width, ky = vb.height / r.height;
    s.querySelectorAll('text, circle').forEach(function (e) {
      var lingkar = e.tagName === 'circle', x = e.getAttribute(lingkar ? 'cx' : 'x'), y = e.getAttribute(lingkar ? 'cy' : 'y');
      e.setAttribute('transform', 'translate(' + x + ' ' + y + ') scale(' + kx + ' ' + ky + ') translate(' + -x + ' ' + -y + ')');
    });
  }
  new ResizeObserver(atur).observe(s);
});
// Kursor (atau jari) di atas grafik: garis tegak, titik, dan kotak berisi waktu serta nilai titik terdekat.
// Dipasang di document supaya berlaku untuk semua grafik di halaman, termasuk yang dirender setelah skrip ini.
(function () {
  // Skrip ini ikut jalan lagi tiap isi halaman ditukar (ganti-isi.js); pendengar di document cukup sekali.
  if (window.gjTunjukTerpasang) return;
  window.gjTunjukTerpasang = true;
  var tip, titik, aktif;
  function sembunyi() {
    if (!aktif) return;
    tip.hidden = titik.hidden = true;
    aktif.querySelector('.gj-kursor').style.display = 'none';
    aktif = null;
  }
  function tunjuk(e) {
    var s = e.target.closest ? e.target.closest('svg.gj[data-gj-titik]') : null;
    if (s !== aktif) sembunyi();
    if (!s) return;
    var data = s._gjTitik || (s._gjTitik = JSON.parse(s.dataset.gjTitik)), m = s.getScreenCTM();
    if (!data.length || !m) return;
    var p = s.createSVGPoint();
    p.x = e.clientX; p.y = e.clientY;
    var vx = p.matrixTransform(m.inverse()).x, d = data[0];
    data.forEach(function (k) { if (Math.abs(k[0] - vx) < Math.abs(d[0] - vx)) d = k; });
    if (!tip) {
      tip = document.body.appendChild(document.createElement('div')); tip.className = 'gj-tip';
      tip.appendChild(document.createElement('b')); tip.appendChild(document.createElement('span'));
      titik = document.body.appendChild(document.createElement('div')); titik.className = 'gj-tip-titik';
    }
    aktif = s;
    var g = s.querySelector('.gj-kursor');
    g.setAttribute('x1', d[0]); g.setAttribute('x2', d[0]); g.style.display = '';
    p.x = d[0]; p.y = d[1];
    var l = p.matrixTransform(m);
    tip.firstChild.textContent = d[2]; tip.lastChild.textContent = d[3];
    tip.hidden = titik.hidden = false;
    titik.style.left = l.x + 'px'; titik.style.top = l.y + 'px';
    var w = tip.offsetWidth, kiri = l.x + 14 + w > window.innerWidth - 8 ? l.x - 14 - w : l.x + 14;
    tip.style.left = Math.max(8, kiri) + 'px'; tip.style.top = Math.max(8, l.y - tip.offsetHeight - 12) + 'px';
  }
  document.addEventListener('pointermove', tunjuk);
  document.addEventListener('pointerdown', tunjuk);
  window.addEventListener('scroll', sembunyi, true);
})();
</script>
@endonce
