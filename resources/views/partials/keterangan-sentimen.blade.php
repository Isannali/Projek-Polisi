{{-- Asal nilai sentimen dan waktu pembaruannya, tampil langsung sebagai catatan kecil (bukan pop-up). Bawaan waktu: perhitungan data terakhir dalam cakupan pengguna. --}}
@php
  $diperbarui = $sentimenDiperbarui ?? app(\App\Services\Wilayah\CakupanTiket::class)->isu(auth()->user())->max('dihitung_pada');
  $diperbarui = $diperbarui ? \App\Support\Zona::waktu(\Illuminate\Support\Carbon::parse($diperbarui)) : null;
@endphp
<p class="ket-sentimen">Sentimen dinilai otomatis dan bisa berubah mengikuti data terbaru. {{ $diperbarui ? 'Data diperbarui '.$diperbarui.'.' : 'Data belum pernah diperbarui.' }}</p>
