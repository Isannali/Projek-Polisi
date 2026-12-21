{{-- Filter multi-pilih berupa cip centang. Pakai: @include('partials.pilih-banyak', ['nama' => 'level', 'label' => 'Level', 'opsi' => ['kritis' => 'Kritis'], 'terpilih' => 'kritis,tinggi']).
     Tanpa centang = semua. Dikirim sebagai nama[]; server membacanya lewat App\Support\Pilihan. --}}
@php $terpilihBanyak = is_array($terpilih ?? null) ? $terpilih : array_filter(explode(',', (string) ($terpilih ?? ''))); @endphp
<fieldset class="fd-banyak">
  <legend>{{ $label }} <span class="fd-banyak-ket">bisa pilih lebih dari satu</span></legend>
  <div class="fd-banyak-cip">
    @foreach ($opsi as $kodeBanyak => $namaBanyak)
      <label><input type="checkbox" name="{{ $nama }}[]" value="{{ $kodeBanyak }}" @checked(in_array((string) $kodeBanyak, $terpilihBanyak, true))><span>{{ $namaBanyak }}</span></label>
    @endforeach
  </div>
</fieldset>
