{{-- Angka publik satu postingan dan tautan ke aslinya. "—" berarti platform tidak memberi angkanya. --}}
@php
  $angka = fn ($nilai) => $nilai === null ? '—' : number_format((int) $nilai, 0, ',', '.');
@endphp
<dl class="metrik-post">
  @foreach (['Tayangan' =>$sumber->impresi_tersedia ? $sumber->impresi : null, 'Suka' => $sumber->jumlah_suka, 'Komentar' => $sumber->jumlah_komentar, 'Dibagikan' => $sumber->jumlah_repost, 'Interaksi' => $sumber->engagement] as $label => $nilai)
    <div><dt>{{ $label }}</dt><dd>{{ $angka($nilai) }}</dd></div>
  @endforeach
</dl>
@if ($sumber->tautanPublik())
  <a class="metrik-post-tautan" href="{{ $sumber->tautanPublik() }}" target="_blank" rel="noopener noreferrer">Buka postingan asli</a>
@else
  <span class="metrik-post-kosong">Tautan postingan tidak tersedia.</span>
@endif
