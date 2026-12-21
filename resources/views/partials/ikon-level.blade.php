{{-- Ikon level: segi delapan = Kritis, segitiga = Tinggi, lingkaran minus = Sedang, lingkaran centang = Rendah, lingkaran polos = belum ada alert.
     Parameter (nama berawalan il supaya tidak bentrok dengan variabel halaman pemanggil; sertakan semuanya): $ilKode (kritis|tinggi|sedang|rendah|kosong), $ilU (ukuran px), $ilWarna (opsional, bawaan palet level), $ilLabel (opsional: ikon bermakna, bukan hiasan). --}}
@php
  $warnaBawaan = ['kritis' => '#DC2626', 'tinggi' => '#EA580C', 'sedang' => '#EAB308', 'rendah' => '#16A34A'];
  $ilKode = $ilKode ?? 'kosong';
  $isiIkon = $ilWarna ?? ($warnaBawaan[$ilKode] ?? '#64748B');
@endphp
<svg viewBox="0 0 48 48" width="{{ $ilU ?? 16 }}" height="{{ $ilU ?? 16 }}" class="rk-lv-ikon" @if ($ilLabel ?? null) role="img" aria-label="{{ $ilLabel }}" @else aria-hidden="true" @endif>@if ($ilKode === 'kritis')<path d="M16 4h16l12 12v16L32 44H16L4 32V16z" fill="{{ $isiIkon }}"/>@elseif ($ilKode === 'tinggi')<path d="M24 5l21 37H3z" fill="{{ $isiIkon }}"/>@elseif ($ilKode === 'sedang')<circle cx="24" cy="24" r="19" fill="{{ $isiIkon }}"/><path d="M15 24h18" stroke="#fff" stroke-width="5" stroke-linecap="round"/>@elseif ($ilKode === 'rendah')<circle cx="24" cy="24" r="19" fill="{{ $isiIkon }}"/><path d="M15 24l6 6 12-12" stroke="#fff" stroke-width="5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>@else<circle cx="24" cy="24" r="19" fill="{{ $isiIkon }}"/>@endif</svg>
