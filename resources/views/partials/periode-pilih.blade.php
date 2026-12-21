{{-- Menu periode di kepala halaman. Perlu $rk (WebController::periodeRingkasan) dan $aksi (alamat halaman untuk rentang tanggal). --}}
<details class="rk-periode" data-rk-periode data-ganti-ikut>
  <summary aria-label="Periode data: {{ $rk['label'] }}">
    <svg class="rk-periode-ikon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#2563EB" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>
    <span class="rk-periode-teks"><b>{{ $rk['judul'] }}</b><small>{{ $rk['detail'] }}</small></span>
    <svg class="rk-periode-panah" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
  </summary>
  <div class="rk-periode-menu" role="list">
    @foreach ($rk['pilihan'] as $p)
      <a role="listitem" href="{{ $p['url'] }}" class="rk-periode-opsi{{ $rk['periode'] === $p['kode'] ? ' is-aktif' : '' }}" @if ($rk['periode'] === $p['kode']) aria-current="true" @endif><span><b>{{ $p['judul'] }}</b><small>{{ $p['detail'] }}</small></span>@if ($rk['periode'] === $p['kode'])<span class="rk-periode-cek" aria-hidden="true">✓</span>@endif</a>
    @endforeach
    <form class="rk-periode-rentang{{ $rk['periode'] === 'rentang' ? ' is-aktif' : '' }}" method="get" action="{{ $aksi }}">
      <b>Rentang tanggal</b>
      @foreach ($rk['lain'] as $k => $v)@if (is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
      <input type="hidden" name="periode" value="rentang">
      <label>Dari <input type="date" name="dari" value="{{ $rk['dari'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
      <label>Sampai <input type="date" name="sampai" value="{{ $rk['sampai'] }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
      <button type="submit" class="fd-btn-outline">Terapkan</button>
    </form>
  </div>
</details>
