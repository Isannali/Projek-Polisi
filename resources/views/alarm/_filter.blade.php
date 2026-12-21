{{-- Isi panel Filter antrean alert (partials.bilah-alat). --}}
{{-- Status dipilih lewat tab di atas pil platform (alarm._pil), bukan di panel ini. --}}
@include('partials.filter-wilayah', ['prefix' => 'ews', 'wilayahFilter' => $wilayahFilter])
{{-- Platform dan level dipilih lewat pil di bawah kotak cari, sama seperti halaman Topik; periode di kanan atas (partials.periode-daftar). --}}
<label for="ewsMention">Sumber
  <select id="ewsMention" name="mention">
    <option value="">Semua sentimen</option>
    <option value="1" @selected(! empty($filter['mention']))>Mention akun resmi</option>
  </select>
</label>
<label for="ewsViral">Viral
  <select id="ewsViral" name="viral">
    <option value="">Semua sentimen</option>
    <option value="1" @selected(($filter['viral'] ?? null) === 1)>Sudah viral</option>
    <option value="potensi" @selected(($filter['viral'] ?? null) === 'potensi')>Potensi viral</option>
  </select>
</label>
