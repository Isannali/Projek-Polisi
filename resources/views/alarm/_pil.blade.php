{{-- Pil Antrean masuk (partials.bilah-alat): status satu pilihan seperti Tiket; platform seperti Topik (satu pilihan, kelompok Media sosial membuka baris platform); level bisa dipilih lebih dari satu. $tabStatus dan $statusAktif dari alarm.index. --}}
<div class="fd-pills" role="group" aria-label="Status sentimen">
  <span class="fd-pill-label">Status</span>
  @foreach ($tabStatus as $kode => $nama)
    <a class="fd-pill{{ $statusAktif === $kode ? ' is-aktif' : '' }}{{ $statusAktif !== $kode && ($jumlahStatus[$kode] ?? 0) === 0 ? ' is-nol' : '' }}" href="{{ $tautan(['verifikasi' => $kode, 'siap_tiket' => null]) }}" @if ($statusAktif === $kode) aria-current="true" @endif>{{ $nama }} <span class="fd-n">{{ number_format($jumlahStatus[$kode] ?? 0, 0, ',', '.') }}</span></a>
  @endforeach
</div>
@php
  $platformAktif = explode(',', (string) $filter['platform'])[0] ?: null; // tautan lama berdaftar: pil mengikuti yang pertama
  $kodeMedsos = \App\Enums\Platform::kelompok('medsos');
  $medsosAktif = $platformAktif === 'medsos' || in_array($platformAktif, $kodeMedsos, true);
  $angkaPlatform = fn ($n) => number_format($n, 0, ',', '.');
@endphp
<div class="fd-pills fd-pills-platform" role="group" aria-label="Platform">
  <span class="fd-pill-label">Platform</span>
  <a class="fd-pill{{ $platformAktif === null ? ' is-aktif' : '' }}" href="{{ $tautan(['platform' => null]) }}" @if ($platformAktif === null) aria-current="true" @endif>Semua <span class="fd-n">{{ $angkaPlatform($jumlahSemuaPlatform) }}</span></a>
  <a class="fd-pill{{ $medsosAktif ? ' is-aktif' : '' }}" href="{{ $tautan(['platform' => $platformAktif === 'medsos' ? null : 'medsos']) }}" aria-expanded="{{ $medsosAktif ? 'true' : 'false' }}" @if ($medsosAktif) aria-current="true" @endif>Media sosial <span class="fd-n">{{ $angkaPlatform($jumlahKelompok['medsos']) }}</span><svg class="fd-pill-chev" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a>
  <a class="fd-pill{{ $platformAktif === 'lain' ? ' is-aktif' : '' }}" href="{{ $tautan(['platform' => $platformAktif === 'lain' ? null : 'lain']) }}" @if ($platformAktif === 'lain') aria-current="true" @endif>{{ \App\Enums\Platform::label('lain') }} <span class="fd-n">{{ $angkaPlatform($jumlahKelompok['lain']) }}</span></a>
</div>
@if ($medsosAktif)
  <div class="fd-pills fd-pills-sub" role="group" aria-label="Platform media sosial">
    <span class="fd-pills-sub-isi">
    <a class="fd-pill{{ $platformAktif === 'medsos' ? ' is-aktif' : '' }}" href="{{ $tautan(['platform' => 'medsos']) }}" @if ($platformAktif === 'medsos') aria-current="true" @endif>Semua</a>
    @foreach ($platformPilihan as $p)
      @continue ($p->value === 'media_online')
      @php $jumlahIni = (int) ($jumlahPlatform[$p->value] ?? 0); @endphp
      @if ($jumlahIni > 0 || $platformAktif === $p->value)
        <a class="fd-pill{{ $platformAktif === $p->value ? ' is-aktif' : '' }}" href="{{ $tautan(['platform' => $platformAktif === $p->value ? 'medsos' : $p->value]) }}" @if ($platformAktif === $p->value) aria-current="true" @endif>{{ \App\Enums\Platform::label($p->value) }} <span class="fd-n">{{ $angkaPlatform($jumlahIni) }}</span></a>
      @endif
    @endforeach
    </span>
  </div>
@endif
<div class="fd-pills fd-pills-level" role="group" aria-label="Level sentimen" data-level-dasar="{{ $tautan(['level' => null]) }}">
  <span class="fd-pill-label">Level</span>
  <a class="fd-pill{{ $levelDipilih === [] ? ' is-aktif' : '' }}" href="{{ $tautan(['level' => null]) }}" @if ($levelDipilih === []) aria-current="true" @endif>Semua level</a>
  @foreach (['rendah' => 'Rendah', 'sedang' => 'Sedang', 'tinggi' => 'Tinggi', 'kritis' => 'Kritis'] as $kode => $nama)
    @php
      $aktifLevel = in_array($kode, $levelDipilih, true);
      $levelBaru = $aktifLevel ? array_diff($levelDipilih, [$kode]) : [...$levelDipilih, $kode];
    @endphp
    <a class="fd-pill fd-pill-lvl-{{ $kode }}{{ $aktifLevel ? ' is-aktif' : '' }}{{ ! $aktifLevel && ($jumlahLevel[$kode] ?? 0) === 0 ? ' is-nol' : '' }}" data-level="{{ $kode }}" href="{{ $tautan(['level' => implode(',', $levelBaru) ?: null]) }}" aria-pressed="{{ $aktifLevel ? 'true' : 'false' }}"><i aria-hidden="true"></i>{{ $nama }} <span class="fd-n">{{ number_format($jumlahLevel[$kode] ?? 0, 0, ',', '.') }}</span></a>
  @endforeach
</div>
@if (config('ews.live_tampil'))<a class="fd-btn fd-btn-outline" href="/live">Siaran live</a>@endif
@include('partials.pil-level-jeda')
