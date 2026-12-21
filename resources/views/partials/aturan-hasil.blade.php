{{-- Aturan nilai penanganan respon (LacakLevel::nilai), mengikuti setelan di Sistem › Poin & respon. Dipakai /keputusan dan /bantuan. --}}
@php
  $ah = app(\App\Services\Konfigurasi\ParameterService::class)->aturan('hasil');
  $ahSama = $ah['berhasil_kritis'] === $ah['berhasil_tinggi'];
@endphp
Dinilai dari level sentimen saat tiket dibuat sampai tiket ditutup. <b>Gagal</b>: tiket dibuat saat Rendah atau Sedang lalu naik ke {{ $ah['gagal_dari_bawah'] === 'tinggi' ? 'Tinggi atau Kritis' : 'Kritis' }}, atau dibuat saat Tinggi lalu naik ke Kritis. <b>Berhasil</b>: tiket yang dibuat saat Rendah atau Sedang dan tidak naik ke {{ $ah['gagal_dari_bawah'] === 'tinggi' ? 'Tinggi atau Kritis' : 'Kritis' }}, atau {{ $ahSama ? 'Tinggi dan Kritis turun ke '.ucfirst($ah['berhasil_kritis']) : 'Tinggi turun ke '.ucfirst($ah['berhasil_tinggi']).' dan Kritis turun ke '.ucfirst($ah['berhasil_kritis']) }}. <b>Dimaklumi</b>: Kritis yang tidak turun ke {{ ucfirst($ah['berhasil_kritis']) }}.@if ($ah != app(\App\Services\Konfigurasi\ParameterService::class)->aturanBawaan('hasil')) Tiket yang ditutup sebelum aturan ini diubah tetap dinilai dengan aturan yang berlaku saat itu.@endif
