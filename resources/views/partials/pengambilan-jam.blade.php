@php
  // Penanda saja: tidak ada tombol atau tautan yang memicu pengambilan data.
  $statusPengambilan = app(\App\Services\Ingesti\StatusPengambilan::class);
  $cakupanPengguna = app(\App\Services\Wilayah\CakupanTiket::class);
  $poldaJam = $cakupanPengguna->isuNasional($penggunaAktif) ? null : $penggunaAktif->perananAktif()->first()?->cakupan;
  $jam = $statusPengambilan->ringkasanJam($poldaJam);
  $akhir = $jam['terakhir'];
  $waktuJam = fn ($waktu) => $waktu->copy()->setTimezone(\App\Support\Zona::nama())->format('H.i');
  $warnaStatus = fn (?string $s) => $s === 'gagal' ? 'gagal' : 'ok';
  $kelasTitik = $jam['berjalan'] ? 'jalan' : ($statusPengambilan->terlambat() !== null || $akhir === null ? ($akhir === null ? 'kosong' : 'gagal') : $warnaStatus($akhir['status']));
  $label = \App\Support\Zona::label();
@endphp
<button type="button" class="pg-jam-tombol" popovertarget="pg-jam" aria-label="Pengambilan data, lihat rincian">
  <span class="pg-titik {{ $kelasTitik }}" aria-hidden="true"></span>
  <span class="pg-jam-teks">
    <span class="pg-jam-judul">Pengambilan data</span>
    <span class="pg-jam-baris">{{ $jam['berjalan'] ? 'Sedang mengambil…' : ($akhir ? $waktuJam($akhir['selesai'] ?? $akhir['mulai']).' '.$label.' · '.number_format($akhir['total'], 0, ',', '.').' postingan' : 'Belum ada pengambilan') }}</span>
  </span>
</button>
<div id="pg-jam" class="pg-jam" popover>
  <button type="button" class="pg-jam-tutup" popovertarget="pg-jam" popovertargetaction="hide" aria-label="Tutup">&times;</button>
  <h2>Pengambilan otomatis tiap jam</h2>
  @if ($akhir)
    <p class="pg-sub">Putaran terakhir {{ $waktuJam($akhir['mulai']) }}–{{ $waktuJam($akhir['selesai'] ?? $akhir['mulai']) }} {{ $label }}</p>
    <div class="pg-besar"><strong>{{ number_format($akhir['total'], 0, ',', '.') }}</strong> postingan masuk</div>
    @if ($akhir['wilayah'] !== null)<p class="pg-sub">{{ number_format($akhir['wilayah'], 0, ',', '.') }} masuk ke wilayah {{ $poldaJam->nama }}</p>@endif
    <ul class="pg-daftar pg-platform">
      @foreach (array_filter($akhir['platform'], fn ($p) => $p['jumlah'] > 0) as $p)
        <li><img src="/assets/img/platforms/{{ $p['ikon'] }}.svg" alt="" width="18" height="18"><span>{{ $p['label'] }}</span><b>{{ number_format($p['jumlah'], 0, ',', '.') }}</b></li>
      @endforeach
    </ul>
    <h3>3 jam terakhir</h3>
    <ul class="pg-daftar">
      @foreach ($jam['riwayat'] as $r)
        <li><span>{{ $waktuJam($r['mulai']) }} {{ $label }}</span><b>{{ number_format($r['baru'], 0, ',', '.') }}</b></li>
      @endforeach
    </ul>
  @else
    <p class="pg-sub">Belum ada pengambilan otomatis.</p>
  @endif
  {{-- Selama dijeda putaran terjadwal dilewati, jadi jam berikutnya tidak dijanjikan. --}}
  @if ($jedaJam = app(\App\Services\Ingesti\KendaliPengambilan::class)->dijedaSampai())
    <p class="pg-kecil pg-kaki">Dijeda sampai {{ \App\Support\Zona::waktu($jedaJam, 'j M, H.i') }} · hanya penanda</p>
  @else
    <p class="pg-kecil pg-kaki">Berikutnya ±{{ $waktuJam($jam['berikutnya']) }} {{ $label }} · hanya penanda, pengambilan berjalan otomatis</p>
  @endif
</div>
<script>
// Layar lebar: popover di kanan sidebar agar menu tetap terlihat; ponsel memakai lembar bawah dari CSS.
document.getElementById('pg-jam').addEventListener('beforetoggle', (e) => {
  const sisi = document.querySelector('.app-sidebar');
  e.target.style.left = e.newState === 'open' && sisi && innerWidth > 760 ? Math.round(sisi.getBoundingClientRect().right + 12) + 'px' : '';
});
</script>
