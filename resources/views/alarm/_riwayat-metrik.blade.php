{{-- Perkembangan interaksi dan tayangan: satu baris ringkas (lonjakan pemicu bila ada, kalau tidak awal → kini), rinciannya di lipatan (4 Des 2026). --}}
@php
  $semuaR = $sumber->metrik->values();
  // Lonjakan terakhir dan angka sebelumnya: selalu ikut di tabel walau sudah lewat dari enam pengecekan terakhir (9 Des 2026).
  $iNaik = $semuaR->filter->lonjakan->keys()->last();
  $naikR = $iNaik !== null ? $semuaR[$iNaik] : null;
  $sebelumNaik = $naikR && $iNaik > 0 ? $semuaR[$iNaik - 1] : null;
  $riwayat = $semuaR->take(-6)->merge(array_filter([$sebelumNaik, $naikR]))->unique('id')->sortBy([['diambil_pada', 'asc'], ['id', 'asc']])->values();
@endphp
@if ($riwayat->count() > 1)
  @php
    $awalR = $riwayat->first();
    $akhirR = $riwayat->last();
    // Awal → kini dengan persen naik; tayangan ikut karena naik cepat bisa dipicu tayangan saja (PantauViral::perbarui).
    $ubahR = fn (?int $a, ?int $b) => number_format($a, 0, ',', '.').' → <b>'.number_format($b, 0, ',', '.').'</b>'
      .($a > 0 ? ' ('.($b >= $a ? '+' : '').round(($b - $a) / $a * 100).'%)' : '');
    $jamR = fn ($m) => $m->diambil_pada->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i');
  @endphp
  <details class="ews-riwayat">
    <summary>
      {{-- Ada lonjakan: tampilkan kenaikan yang memicunya (dasar Data Potensi Viral), bukan hanya enam pengecekan terakhir. --}}
      @if ($sebelumNaik)
        <b class="ews-naik-cepat">Naik cepat {{ $jamR($naikR) }}</b>
        interaksi: {!! $ubahR($sebelumNaik->engagement, $naikR->engagement) !!}@if ($sebelumNaik->impresi !== null && $naikR->impresi !== null) · tayangan: {!! $ubahR($sebelumNaik->impresi, $naikR->impresi) !!}@endif
        @if ($akhirR->id !== $naikR->id)· kini interaksi <b>{{ number_format($akhirR->engagement, 0, ',', '.') }}</b>@if ($akhirR->impresi !== null), tayangan <b>{{ number_format($akhirR->impresi, 0, ',', '.') }}</b>@endif @endif
      @else
        Perkembangan interaksi: {!! $ubahR($awalR->engagement, $akhirR->engagement) !!}@if ($awalR->impresi !== null && $akhirR->impresi !== null) · tayangan: {!! $ubahR($awalR->impresi, $akhirR->impresi) !!}@endif sejak {{ $jamR($awalR) }}
      @endif
    </summary>
    <table>
      <thead><tr><th scope="col">Waktu</th><th scope="col" class="num">Interaksi</th><th scope="col" class="num">Tayangan</th></tr></thead>
      <tbody>@foreach ($riwayat as $m)<tr><td>{{ $jamR($m) }}</td><td class="num">{{ number_format($m->engagement, 0, ',', '.') }}</td><td class="num">{{ $m->impresi !== null ? number_format($m->impresi, 0, ',', '.') : '—' }}</td></tr>@endforeach</tbody>
    </table>
  </details>
@endif
