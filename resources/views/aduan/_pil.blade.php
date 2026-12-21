{{-- Pil status aduan dan tombol Catat aduan (partials.bilah-alat). --}}
<nav class="fd-pills" aria-label="Status aduan">
  <span class="fd-pill-label">Status</span>
  @foreach ($tabs as $kode => $nama)
    <a class="fd-pill{{ $tab === $kode ? ' is-aktif' : '' }}" href="{{ $tautan(['status' => $kode]) }}" @if ($tab === $kode) aria-current="page" @endif>{{ $nama }} <span class="fd-n">{{ $jumlah[$kode] ?? 0 }}</span></a>
  @endforeach
</nav>
<button type="button" class="fd-btn fd-btn-primary ant-catat" data-catat-aduan>Catat aduan</button>
