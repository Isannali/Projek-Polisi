{{-- Isi panel Filter Ringkasan (partials.bilah-alat). --}}
{{-- Level ada di baris pil di bawah platform, bukan di panel ini (4 Desember 2026). --}}
<label for="fd-wilayah">Wilayah
  <select id="fd-wilayah" name="wilayah" data-cari="Cari wilayah"><option value="">Semua wilayah Anda</option>@foreach ($opsiWilayah as $opsi)<option value="{{ $opsi->id }}" @selected($f['wilayahId'] === $opsi->id)>{{ $opsi->nama }}</option>@endforeach</select>
</label>
<label for="fd-rentang">Rentang
  <select id="fd-rentang" name="rentang" onchange="this.form.dari.value = this.form.sampai.value = ''">@if ($f['dari'] || $f['sampai'])<option value="" selected>Sesuai tanggal di bawah</option>@endif @foreach (\App\Support\Rentang::opsi() as $kode => $label)<option value="{{ $kode }}" @selected($rentang === $kode && ! $f['dari'] && ! $f['sampai'])>{{ $label }}</option>@endforeach</select>
</label>
<fieldset class="fd-tanggal">
  <legend>Atau pilih tanggal</legend>
  <label for="fd-dari">Dari<input id="fd-dari" type="date" name="dari" value="{{ $f['dari'] }}" max="{{ now(\App\Support\Zona::nama())->toDateString() }}"></label>
  <label for="fd-sampai">Sampai<input id="fd-sampai" type="date" name="sampai" value="{{ $f['sampai'] }}" max="{{ now(\App\Support\Zona::nama())->toDateString() }}"></label>
</fieldset>
