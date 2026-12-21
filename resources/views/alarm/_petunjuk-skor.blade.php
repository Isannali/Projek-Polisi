{{-- Isi pop-up "Cara membaca angka" (partials.cara-baca) untuk skor dan level; tombol [data-skor-info] membukanya. --}}
@push('cara-baca')
<div id="ews-info-skor" class="ews-info-panel">
@include('partials.isi-skor')
</div>
@endpush
