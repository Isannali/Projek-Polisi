{{-- Isi panel Filter Prioritas pimpinan (partials.bilah-alat). --}}
<label for="pm-prioritas">Prioritas
  <select id="pm-prioritas" name="prioritas">
    <option value="">Semua tiket aktif</option>
    @foreach ($opsiPrioritas as $kode => $label)<option value="{{ $kode }}" @selected($prioritas === $kode)>{{ $label }}</option>@endforeach
  </select>
</label>
@include('partials.pilih-banyak', ['nama' => 'status', 'label' => 'Status tiket', 'opsi' => $opsiStatus, 'terpilih' => $status])
<label for="pm-satuan">Satuan tujuan
  <select id="pm-satuan" name="satuan" data-cari="Cari satuan">
    <option value="">Semua satuan</option>
    @foreach ($satuanPilihan as $item)<option value="{{ $item->id }}" @selected($satuan === $item->id)>{{ $item->nama }}</option>@endforeach
  </select>
</label>
