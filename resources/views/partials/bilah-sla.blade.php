{{-- Bilah batas penanganan: satu logika warna untuk semua daftar (biru < 75%, kuning >= 75%, merah lewat). Legendanya: partials.legenda-sla. --}}
@php
  $lewatBilah = ! $tiket->status->selesai() && $tiket->sla_batas_at && $tiket->sla_batas_at->isPast();
  $targetBilah = ($tiket->created_at && $tiket->sla_batas_at) ? max(1, (int) abs($tiket->created_at->diffInMinutes($tiket->sla_batas_at))) : null;
  $persenBilah = $targetBilah ? min(100, (int) abs($tiket->created_at->diffInMinutes($tiket->ditutup_pada ?? now())) / $targetBilah * 100) : 0;
@endphp
@if ($targetBilah && $tiket->status->value !== 'tertangani')
  <div class="tk-ref-bar"><i class="{{ $lewatBilah ? 'lewat' : ($persenBilah >= 75 ? 'dekat' : 'aman') }}" style="width:{{ $lewatBilah ? 100 : $persenBilah }}%"></i></div>
@endif
