{{-- Akan terlambat dan aturan eskalasi: di kolom kanan saat ada respon terpilih, di bawah halaman bila tidak. --}}
@use('App\Support\Zona')
  <section class="fd-card tc-kartu" aria-labelledby="es-akan">
    <div><h2 id="es-akan">Hampir terlambat · {{ $jumlahAkanLewat }}</h2><p class="fd-muted">Batasnya kurang dari {{ Zona::durasi($peringatanMenit) }} lagi.</p></div>
    @forelse ($daftarAkanLewat as $item)
      <div class="tc-wa-nomor">
        <div class="tc-utama"><a class="tc-judul" href="/tiket/{{ $item->id }}">{{ $item->ringkasan }}</a><span class="tc-meta"><span class="fd-n">{{ $item->nomor }}</span> · {{ $item->satuanTujuan->nama }} · sisa <b class="fd-n">{{ Zona::durasi((int) $sekarang->diffInMinutes($item->sla_batas_at)) }}</b></span></div>
        @if ($bisaDiingatkan->contains($item->id))<form method="post" action="/eskalasi/{{ $item->id }}/ingatkan-pic">@csrf<button class="fd-btn fd-btn-outline">Ingatkan piket SPKT</button></form>@endif
      </div>
    @empty<p class="fd-muted">Tidak ada.</p>@endforelse
  </section>
  <section class="fd-card tc-kartu" aria-labelledby="es-aturan">
    <div><h2 id="es-aturan">Yang terjadi otomatis</h2><p class="fd-muted">Pengingat dan kenaikan yang dijalankan sistem tanpa tindakan Anda.</p></div>
    <ol class="tc-aturan"><li><b>Setelah 15 menit</b> <span>Piket SPKT diingatkan bila tiket belum diterima.</span></li><li><b>{{ $peringatanMenit }} menit sebelum batas</b> <span>Petugas, piket Polres, dan supervisor diingatkan.</span></li><li><b>Lewat {{ $sla }} jam</b> <span>Naik ke Polda.</span></li><li><b>Lewat {{ 2 * $sla }} jam</b> <span>Naik ke Mabes.</span></li></ol>
  </section>
