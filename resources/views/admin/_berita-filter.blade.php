{{-- Isi panel Filter berita (partials.bilah-alat). --}}
<label for="berita-f-status">Status publikasi
  <select id="berita-f-status" name="status"><option value="">Semua status</option><option value="tampil" @selected($status === 'tampil')>Dipublikasikan</option><option value="sembunyi" @selected($status === 'sembunyi')>Disembunyikan</option></select>
</label>
