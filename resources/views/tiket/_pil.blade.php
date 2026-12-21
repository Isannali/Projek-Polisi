{{-- Pil cepat gaya C untuk halaman menu Respon (partials.bilah-alat pilView). $pil: [['label', 'url', 'aktif' => bool, 'jumlah' => ?int, 'merah' => ?bool]]. --}}
<div class="fd-pills" role="group" aria-label="{{ $labelPil ?? 'Status' }}">
  <span class="fd-pill-label">Status</span>
  @foreach ($pil as $p)
    <a class="fd-pill{{ $p['aktif'] ? ' is-aktif' : '' }}{{ ($p['merah'] ?? false) ? ' tc-pill-merah' : '' }}" href="{{ $p['url'] }}" @if ($p['aktif']) aria-current="true" @endif>{{ $p['label'] }}@if (isset($p['jumlah'])) <span class="fd-n">{{ number_format($p['jumlah'], 0, ',', '.') }}</span>@endif</a>
  @endforeach
</div>
@isset($tautanLevel)
  {{-- Baris level di bawah status, pola yang sama dengan Topik dan Antrean masuk: bisa pilih lebih dari satu. --}}
  <div class="fd-pills fd-pills-level" role="group" aria-label="Level" data-level-dasar="{{ $tautanLevel([$paramLevel => null]) }}" data-param="{{ $paramLevel }}">
    <span class="fd-pill-label">Level</span>
    <a class="fd-pill{{ $levelDipilih === [] ? ' is-aktif' : '' }}" href="{{ $tautanLevel([$paramLevel => null]) }}" @if ($levelDipilih === []) aria-current="true" @endif>Semua level</a>
    @foreach (['rendah' => 'Rendah', 'sedang' => 'Sedang', 'tinggi' => 'Tinggi', 'kritis' => 'Kritis'] as $kode => $nama)
      @php
        $aktifLevel = in_array($kode, $levelDipilih, true);
        $levelBaru = $aktifLevel ? array_diff($levelDipilih, [$kode]) : [...$levelDipilih, $kode];
      @endphp
      <a class="fd-pill fd-pill-lvl-{{ $kode }}{{ $aktifLevel ? ' is-aktif' : '' }}" data-level="{{ $kode }}" href="{{ $tautanLevel([$paramLevel => implode(',', $levelBaru) ?: null]) }}" aria-pressed="{{ $aktifLevel ? 'true' : 'false' }}"><i aria-hidden="true"></i>{{ $nama }}</a>
    @endforeach
  </div>
  @include('partials.pil-level-jeda')
@endisset
