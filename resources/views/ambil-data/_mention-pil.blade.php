{{-- Pil platform Mention base (partials.bilah-alat). Semua platform medsos lalu Media lain (berita) selalu tampil (urutan Platform::urutan()), walau hitungannya 0. Hitungan mengikuti periode, cakupan, dan cari, tanpa saringan platform. --}}
{{-- Pil sentimen (QC 15 Des 2026) menyaring hitungan, baris, dan isi; hanya Belum dinilai yang berangka. Platform dan sentimen saling mewarisi. --}}
@php
  $url = fn (?string $kode, ?string $sen = null) => '/ambil-data/mention?'.http_build_query(array_filter(['q' => $q, 'urut' => $urut === 'jumlah' ? null : $urut, 'periode' => $rk['periode'],
    'dari' => $rk['periode'] === 'rentang' ? $rk['dari'] : null, 'sampai' => $rk['periode'] === 'rentang' ? $rk['sampai'] : null, 'platform' => $kode, 'sentimen' => $sen, 'polda' => ($polda ?? null)?->id], fn ($v) => $v !== null && $v !== ''));
@endphp
<div class="fd-pills" role="group" aria-label="Platform">
  <span class="fd-pill-label">Platform</span>
  <a class="fd-pill{{ $platformTerpilih === null ? ' is-aktif' : '' }}" href="{{ $url(null, $sentimen) }}" @if ($platformTerpilih === null) aria-current="true" @endif>Semua <span class="fd-n">{{ $angka(array_sum($men['perPlatform'])) }}</span></a>
  @foreach ($platformPilihan as $kode)
    @php $n = (int) ($men['perPlatform'][$kode === 'lain' ? 'media_online' : $kode] ?? 0); @endphp
    <a class="fd-pill{{ $platformTerpilih === $kode ? ' is-aktif' : '' }}{{ $platformTerpilih !== $kode && $n === 0 ? ' is-nol' : '' }}" href="{{ $url($kode, $sentimen) }}" @if ($platformTerpilih === $kode) aria-current="true" @endif>{{ $kode === 'lain' ? 'Media lain' : \App\Enums\Platform::label($kode) }} <span class="fd-n">{{ $angka($n) }}</span></a>
  @endforeach
</div>
<div class="fd-pills" role="group" aria-label="Sentimen">
  <span class="fd-pill-label">Sentimen</span>
  @foreach ([null => 'Semua', 'negatif' => 'Negatif', 'netral' => 'Netral', 'positif' => 'Positif', 'belum' => 'Belum dinilai'] as $kode => $label)
    @php $kode = $kode === '' ? null : $kode; @endphp
    <a class="fd-pill{{ $sentimen === $kode ? ' is-aktif' : '' }}" href="{{ $url($platformTerpilih, $kode) }}" @if ($sentimen === $kode) aria-current="true" @endif>{{ $label }}@if ($kode === 'belum' && $belumDinilai !== null) <span class="fd-n">{{ $angka($belumDinilai) }}</span>@endif</a>
  @endforeach
</div>
