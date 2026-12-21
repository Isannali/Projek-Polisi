{{-- Isi panel Filter aduan (partials.bilah-alat). --}}
@include('partials.pilih-banyak', ['nama' => 'kanal', 'label' => 'Kanal', 'opsi' => $kanal, 'terpilih' => $saring['kanal']])
