{{-- Tren per kasus (QC 15 Des 2026): postingan semua sumber di topik alert ini yang masuk tiap hari, dan interaksinya saat ini.
     Dari data yang sudah ada; tampil bila topiknya punya lebih dari satu postingan dalam 7 hari. --}}
@php
  $trenKasus = $trenKasus ?? [];
  $totalKasus = array_sum(array_column($trenKasus, 'postingan'));
  $puncakKasus = max(1, ...array_column($trenKasus, 'postingan') ?: [0]);
@endphp
@if ($totalKasus > 1)
<section class="ews-kasus" aria-labelledby="ews-kasus-judul">
  <h3 id="ews-kasus-judul">Tren kasus</h3>
  <p class="ews-kurva-sub"><span>7 hari terakhir · {{ number_format($totalKasus, 0, ',', '.') }} postingan di topik ini, semua sumber</span></p>
  <ol class="ews-kasus-hari">
    @foreach ($trenKasus as $tgl => $h)
      <li @if ($loop->last) class="is-ini" @endif>
        <span class="ews-kasus-tgl">{{ $loop->last ? 'Hari ini' : \Illuminate\Support\Carbon::parse($tgl)->locale('id')->translatedFormat('d M') }}</span>
        <span class="ews-kasus-bar" aria-hidden="true"><i style="width:{{ round(100 * $h['postingan'] / $puncakKasus) }}%"></i></span>
        <b>{{ number_format($h['postingan'], 0, ',', '.') }} postingan</b>
        <small>{{ number_format($h['interaksi'], 0, ',', '.') }} interaksi</small>
      </li>
    @endforeach
  </ol>
</section>
@endif
