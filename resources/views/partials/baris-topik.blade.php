{{-- Satu baris panel "Topik teramai" di dasbor: nama pendek topik, level, jumlah postingan, dan bar tipis. Tanpa menu Alert tidak bertaut. --}}
@php($isuT = $t['isu'])
<{{ $bolehAlarm ? 'a href=/alarm?id='.$isuT->id : 'div' }} class="kt-baris" title="{{ $isuT->kejadian?->judul ?? $isuT->judul() }}">
  <span class="kt-atas"><span class="kt-nama">{{ $isuT->labelPendek() }}</span><span class="badge {{ $isuT->level->kelasBadge() }}">{{ $isuT->level->label() }}</span><b class="fd-n">{{ $angka($t['n']) }}</b></span>
  <span class="fd-meter kt-bar" aria-hidden="true"><i style="width:{{ round($t['n'] / $maksTeramai * 100) }}%"></i></span>
</{{ $bolehAlarm ? 'a' : 'div' }}>
