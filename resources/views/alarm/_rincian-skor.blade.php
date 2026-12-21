@php
  $faktorIsu = $terpilih->faktor ?? [];
  $bobotSkor = \App\Services\Ews\SkorEws::bobot();
  $bobotDipakai = array_key_exists('komentar', $faktorIsu) ? \App\Services\Ews\SkorEws::bobotEfektif($faktorIsu) : [];
  $namaFaktor = ['narasi' => 'Narasi negatif', 'komentar' => 'Komentar negatif', 'tayangan' => 'Tayangan', 'share' => 'Interaksi'];
  $negatifKonten = $konten->where('sentimen', 'negatif');
  $labelSkorNegatif = [-3 => 'perkara berat', -2 => 'keluhan serius', -1 => 'keluhan ringan'];
@endphp
<section class="ews-skor-rincian" aria-labelledby="ews-rincian-skor-title">
  <h3 id="ews-rincian-skor-title">Dari mana skor {{ number_format($terpilih->skor, 0, ',', '.') }}% berasal</h3>
  @if (array_key_exists('komentar', $faktorIsu))
    {{-- Ringkas (4 Des 2026): tiap indikator "poin/bobot" dengan bilah porsi negatif, bukan tabel empat kolom. --}}
    <ul class="ews-skor-faktor">
      @foreach ($bobotSkor as $kode => $bobot)
        @php
          $porsi = $faktorIsu[$kode] ?? null;
          $maks = ($bobotDipakai[$kode] ?? 0) * 100;
          $angkaRingkas = fn ($n) => preg_replace('/,0$/', '', number_format($n, 1, ',', '.'));
        @endphp
        <li @if ($porsi === null) class="tanpa-data" @endif>
          <span>{{ $namaFaktor[$kode] }}</span>
          @if ($porsi === null)
            <strong>—</strong><small>belum ada data, bobot {{ number_format($bobot * 100, 0, ',', '.') }}% dibagi ke indikator lain</small>
          @else
            <strong>{{ $angkaRingkas($maks * (float) $porsi) }}<small>/{{ $angkaRingkas($maks) }}</small></strong>
            <i aria-hidden="true" style="--isi: {{ round((float) $porsi * 100) }}%"></i>
            <small>{{ number_format($porsi * 100, 0, ',', '.') }}% dari nilai penuh</small>
          @endif
        </li>
      @endforeach
    </ul>
  @else
    <p>Skor sentimen ini belum dihitung ulang dengan cara hitung terbaru.</p>
  @endif
  {{-- Hanya yang menambah informasi: satu postingan negatif dari satu sudah terbaca dari "Sentimen negatif" di atas. --}}
  @php
    $tandaSkor = $negatifKonten->groupBy('skor_sentimen')->sortKeys()->map(fn ($g, $s) => $g->count().' postingan '.(isset($labelSkorNegatif[(int) $s]) ? 'berisi '.$labelSkorNegatif[(int) $s] : 'negatif'))->values()->all();
    if ($konten->count() > 1) { array_unshift($tandaSkor, $negatifKonten->count().' dari '.$konten->count().' postingan negatif'); }
    if ($terpilih->anomali_pada) { $tandaSkor[] = 'ada lonjakan'; }
    if ($mentionResmi->count() > 0) { $tandaSkor[] = $mentionResmi->count().' sebutan akun resmi'; }
  @endphp
  @if ($tandaSkor)<p class="ews-skor-tanda">@foreach ($tandaSkor as $tanda)<span>{{ $tanda }}</span>@endforeach</p>@endif
  <p><button type="button" class="btn btn-sm btn-ghost" data-skor-info aria-haspopup="dialog" aria-controls="cara-baca">Lihat aturan level dan landasannya</button></p>
</section>
