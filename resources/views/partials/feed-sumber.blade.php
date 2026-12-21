@php
  $tautanAsli = $s->tautanPublik();
  $waktuSumber = $s->diambil_pada ? $kapan($s->diambil_pada) : null;
  $isiSumber = trim((string) $s->teks) !== '' ? \Illuminate\Support\Str::limit($s->teks, 140) : '(tanpa teks)';
@endphp
<div class="fd-src">
  <img class="fd-pa fd-pa-sumber" src="{{ $logo($s->platform) }}" alt="" width="28" height="28">
  <span class="fd-src-isi"><b>{{ $isiSumber }}</b>
    <span class="fd-src-meta">{{ $s->akun ? $s->akun.' · ' : '' }}{{ \App\Enums\Platform::label($s->platform) }}{{ $waktuSumber ? ' · '.$waktuSumber : '' }}@if ($s->impresi_tersedia && $s->impresi) · <span class="fd-src-par"><span class="fd-n">{{ $angka($s->impresi) }}</span> tayangan</span> @endif @if ($s->jumlah_suka) · <span class="fd-src-par"><span class="fd-n">{{ $angka($s->jumlah_suka) }}</span> suka</span> @endif</span>
    {{-- Level cukup sekali di judul topik; di postingan hanya bila berbeda. Skor ada di halaman alert. --}}
    @php $bedaLevel = ! empty($isuS) && $isuS->level !== ($levelTopik ?? null); @endphp
    @if ($bedaLevel || $s->asal === 'cepat')
      <span class="fd-src-level">@if ($bedaLevel)<span class="badge {{ $isuS->level->kelasBadge() }}">{{ $isuS->level->label() }}</span>@endif @if ($s->asal === 'cepat')<span class="badge badge-cepat">Ambil cepat</span>@endif</span>
    @endif
  </span>
  @if ($tautanAsli)<a class="fd-buka" href="{{ $tautanAsli }}" target="_blank" rel="noopener noreferrer">Buka ↗</a>@endif
</div>
