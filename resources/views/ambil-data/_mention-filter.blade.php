{{-- Isi panel Filter Mention base (partials.bilah-alat): saringan Polda, hanya untuk pengguna yang cakupannya lebih dari satu Polda (QC 16 Des 2026). --}}
<label for="mn-polda">Polda
  <select id="mn-polda" name="polda" data-cari="Cari Polda"><option value="">Semua Polda</option>@foreach ($poldaPilihan as $opsi)<option value="{{ $opsi->id }}" @selected($polda?->id === $opsi->id)>{{ $opsi->nama }}</option>@endforeach</select>
</label>
