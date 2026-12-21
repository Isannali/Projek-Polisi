{{-- Lingkup sementara Mabes dan Polda: hanya pilihan Polda, tanpa Polres. --}}
@php($poldaPilihan = $wilayahFilter['poldaPilihan'])
@if ($poldaPilihan->count() > 1)
  <label for="{{ $prefix }}Polda">Polda
    <select id="{{ $prefix }}Polda" name="polda" data-cari="Cari Polda">
      <option value="">Semua Polda</option>
      @foreach ($poldaPilihan as $poldaItem)
        <option value="{{ $poldaItem->id }}" @selected($wilayahFilter['polda'] === $poldaItem->id)>{{ $poldaItem->nama }}</option>
      @endforeach
    </select>
  </label>
@endif
