{{-- Pil platform Ringkasan (partials.bilah-alat). --}}
<div class="fd-pills" role="group" aria-label="Jumlah postingan per platform">
  <span class="fd-pill-label">Postingan</span>
  <a class="fd-pill{{ $f['platform'] === null ? ' is-aktif' : '' }}" href="{{ $url(['platform' => null]) }}" @if ($f['platform'] === null) aria-current="true" @endif>Semua postingan <span class="fd-n">{{ $angka($totalPostingan) }}</span></a>
  @php
    $kodeMedsos = \App\Enums\Platform::kelompok('medsos');
    $hitung = fn (string $kode) => collect(\App\Enums\Platform::kelompok($kode))->sum(fn ($k) => (int) ($perPlatform[$k] ?? 0));
    $medsosAktif = $f['platform'] === 'medsos' || in_array($f['platform'], $kodeMedsos, true);
  @endphp
  <a class="fd-pill{{ $medsosAktif ? ' is-aktif' : '' }}" href="{{ $url(['platform' => $f['platform'] === 'medsos' ? null : 'medsos']) }}" aria-expanded="{{ $medsosAktif ? 'true' : 'false' }}" @if ($medsosAktif) aria-current="true" @endif>Media sosial <span class="fd-n">{{ $angka($hitung('medsos')) }}</span><svg class="fd-pill-chev" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a>
  <a class="fd-pill{{ $f['platform'] === 'lain' ? ' is-aktif' : '' }}" href="{{ $url(['platform' => $f['platform'] === 'lain' ? null : 'lain']) }}" @if ($f['platform'] === 'lain') aria-current="true" @endif>Media lain <span class="fd-n">{{ $angka($hitung('lain')) }}</span></a>
</div>
@if ($medsosAktif)
  <div class="fd-pills fd-pills-sub" role="group" aria-label="Platform media sosial">
    <span class="fd-pills-sub-isi">
    <a class="fd-pill{{ $f['platform'] === 'medsos' ? ' is-aktif' : '' }}" href="{{ $url(['platform' => 'medsos']) }}" @if ($f['platform'] === 'medsos') aria-current="true" @endif>Semua</a>
    @foreach (array_values(array_diff($kodeMedsos, ['facebook_group'])) as $kodePlatform)
      @php $jumlahPlatform = $hitung($kodePlatform); @endphp
      @if ($jumlahPlatform > 0 || $f['platform'] === $kodePlatform)
        <a class="fd-pill{{ $f['platform'] === $kodePlatform ? ' is-aktif' : '' }}" href="{{ $url(['platform' => $f['platform'] === $kodePlatform ? 'medsos' : $kodePlatform]) }}" @if ($f['platform'] === $kodePlatform) aria-current="true" @endif>{{ \App\Enums\Platform::label($kodePlatform) }} <span class="fd-n">{{ $angka($jumlahPlatform) }}</span></a>
      @endif
    @endforeach
    </span>
  </div>
@endif
{{-- Level selalu terlihat di bawah platform; klik untuk menambah atau melepas level (bisa lebih dari satu). --}}
<div class="fd-pills fd-pills-level" role="group" aria-label="Level topik" data-level-dasar="{{ $url(['level' => null]) }}">
  <span class="fd-pill-label">Level</span>
  <a class="fd-pill{{ $f['level'] === [] ? ' is-aktif' : '' }}" href="{{ $url(['level' => null]) }}" @if ($f['level'] === []) aria-current="true" @endif>Semua level</a>
  @foreach (array_reverse($namaLevel, true) as $kodeLevel => $labelLevel)
    @php
      $aktifLevel = in_array($kodeLevel, $f['level'], true);
      $levelBaru = $aktifLevel ? array_values(array_diff($f['level'], [$kodeLevel])) : array_values(array_intersect(array_keys($namaLevel), [...$f['level'], $kodeLevel]));
    @endphp
    <a class="fd-pill fd-pill-lvl-{{ $kodeLevel }}{{ $aktifLevel ? ' is-aktif' : '' }}" data-level="{{ $kodeLevel }}" href="{{ $url(['level' => implode(',', $levelBaru) ?: null]) }}" aria-pressed="{{ $aktifLevel ? 'true' : 'false' }}"><i aria-hidden="true"></i>{{ $labelLevel }}</a>
  @endforeach
</div>
@include('partials.pil-level-jeda')
