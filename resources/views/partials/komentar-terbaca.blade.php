{{-- Sentimen komentar yang sudah dibaca SAS untuk satu postingan ($s): satu bilah dan tiga persen (4 Des 2026; persen sejak 10 Des 2026). Netral = terbaca dikurangi negatif dan positif. --}}
@php
  $angkaK = fn ($n) => number_format((int) $n, 0, ',', '.');
  $bersentimenK = (int) $s->komentar_negatif + (int) $s->komentar_positif;
  $netralK = max(0, (int) $s->komentar_dicek - $bersentimenK);
  $dasarK = max(1, (int) $s->komentar_dicek);
  // Ditulis persen dari komentar yang dibaca (10 Des 2026). Netral = sisa, supaya jumlahnya 100; yang ada tapi di bawah 1% ditulis "<1%".
  $negP = (int) round((int) $s->komentar_negatif / $dasarK * 100);
  $posP = (int) round((int) $s->komentar_positif / $dasarK * 100);
  $persenK = fn (int $p, int $n) => ($n > 0 && $p < 1 ? '<1' : $p).'%';
@endphp
@once
<style>
  .komentar-terbaca { display:flex; flex-wrap:wrap; align-items:center; gap:var(--sp-2) var(--sp-3); margin-top:var(--sp-3); font-size:var(--fs-13); color:var(--c-ink-2); }
  .komentar-terbaca .kt-bar { display:flex; flex:1 1 160px; max-width:260px; height:8px; border-radius:var(--r-xs); overflow:hidden; background:var(--c-line-2); }
  .komentar-terbaca .kt-bar i { display:block; height:100%; }
  .komentar-terbaca .kt-neg { color:var(--c-kritis-tx); } .komentar-terbaca .kt-bar .kt-neg { background:var(--c-kritis); }
  .komentar-terbaca .kt-pos { color:var(--c-rendah-tx); } .komentar-terbaca .kt-bar .kt-pos { background:var(--c-rendah); }
</style>
@endonce
@if ($s->komentar_dicek !== null)
  <div class="komentar-terbaca">
    <span>{{ $angkaK($s->komentar_dicek) }} komentar dibaca</span>
    <span class="kt-bar" aria-hidden="true"><i class="kt-neg" style="width:{{ round((int) $s->komentar_negatif / $dasarK * 100, 1) }}%"></i><i class="kt-pos" style="width:{{ round((int) $s->komentar_positif / $dasarK * 100, 1) }}%"></i></span>
    <span title="{{ $angkaK($s->komentar_negatif) }} negatif, {{ $angkaK($s->komentar_positif) }} positif, {{ $angkaK($netralK) }} netral"><b class="kt-neg">{{ $persenK($negP, (int) $s->komentar_negatif) }} negatif</b> · <b class="kt-pos">{{ $persenK($posP, (int) $s->komentar_positif) }} positif</b> · {{ $persenK(max(0, 100 - $negP - $posP), $netralK) }} netral</span>
  </div>
@elseif (app(\App\Services\Konfigurasi\ParameterService::class)->nilai('komentar_aktif') && (int) $s->jumlah_komentar > 0)
  <div class="komentar-terbaca">Komentar belum dibaca. Akan dibaca pada putaran pemantauan berikutnya.</div>
@endif
