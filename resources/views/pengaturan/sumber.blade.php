<section class="card panel card-accent pg-anchor" id="pg-sumber" aria-labelledby="pg-riwayat-judul">
  {{-- Kotak "Sumber data yang diambil" disembunyikan atas permintaan (4 Des 2026). Status aktif tiap sumber tetap berlaku
       dan sumber yang ditolak penyedia tetap dinonaktifkan otomatis; riwayat di bawah tetap menandainya "nonaktif". --}}
  <div class="panel-head">
    <div>
      <h3 id="pg-riwayat-judul">Riwayat pengambilan</h3>
      <p class="sub">Sepuluh putaran terakhir dengan hasil per sumber.</p>
    </div>
  </div>
  <div class="table-wrap">
    <table class="tix pg-tbl adc-kartu">
      <thead><tr><th scope="col">Mulai ({{ \App\Support\Zona::label() }})</th><th scope="col">Dijalankan oleh</th><th scope="col">Status</th><th scope="col" class="num">Baru</th><th scope="col" class="num">Duplikat</th><th scope="col">Konten per sumber</th></tr></thead>
      <tbody>
        @forelse ($riwayatAmbil as $log)
          <tr>
            <td><strong>{{ $log->mulai->copy()->setTimezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('d M, H.i') }}</strong></td>
            <td data-label="Dijalankan oleh">{{ ucfirst($log->pemicu) }}</td>
            <td data-label="Status">{{ $log->status === 'berjalan' && $log->mulai->lt(now()->subHour()) ? 'Terputus' : ($log->hanyaKuota() ? 'Menunggu jatah kredit' : ucfirst($log->status)) }}</td>
            <td class="num" data-label="Baru">{{ $log->baru }}</td>
            <td class="num" data-label="Duplikat">{{ $log->duplikat }}</td>
            <td data-label="Per sumber">
              {{-- Satu cip per sumber; pesan galat yang sama digabung jadi satu baris di bawahnya (4 Des 2026: sebelumnya diulang per sumber). --}}
              @php
                $catatanSumber = [];
                foreach ($log->per_platform ?? [] as $kode => $hasil) {
                  if (($hasil['gagal'] ?? 0) > 0) {
                    $jenisGalat = ($hasil['item'] ?? 0) > 0 ? 'sebagian' : 'gagal';
                    $catatanSumber[$jenisGalat.'|'.($hasil['galat'] ?? 'rinciannya ada di catatan server')][] = $namaPlatform[$kode] ?? $kode;
                  }
                }
              @endphp
              <div class="pg-sumber">
                @foreach ($log->per_platform ?? [] as $kode => $hasil)
                  @php $gagalSumber = ($hasil['gagal'] ?? 0) > 0; $adaItem = ($hasil['item'] ?? 0) > 0; $kuota = ($hasil['dilewati_kuota'] ?? 0) > 0; @endphp
                  @if ($hasil['nonaktif'] ?? false)
                    <span class="pg-cip is-mati">{{ $namaPlatform[$kode] ?? $kode }} <b>nonaktif</b></span>
                  @elseif ($gagalSumber && ! $adaItem)
                    <span class="pg-cip is-gagal">{{ $namaPlatform[$kode] ?? $kode }} <b>gagal</b></span>
                  @elseif ($kuota && ! $gagalSumber && ! ($hasil['berhasil'] ?? 0))
                    <span class="pg-cip">{{ $namaPlatform[$kode] ?? $kode }} <b>menunggu jatah kredit</b></span>
                  @else
                    <span class="pg-cip{{ $gagalSumber ? ' is-sebagian' : '' }}">{{ $namaPlatform[$kode] ?? $kode }} <b>{{ $hasil['item'] ?? 0 }}</b>@if ($gagalSumber) <i aria-hidden="true">!</i>@endif @if ($kuota) <small>jatah habis</small>@endif</span>
                  @endif
                @endforeach
              </div>
              @foreach ($catatanSumber as $kunciGalat => $namaGalat)
                @php [$jenisGalat, $teksGalat] = explode('|', $kunciGalat, 2); @endphp
                <p class="pg-catatan is-{{ $jenisGalat }}"><b>{{ implode(', ', $namaGalat) }}:</b> {{ $jenisGalat === 'sebagian' ? 'sebagian kata kunci belum terambil' : 'gagal' }} · {{ $teksGalat }}</p>
              @endforeach
              @if ($log->galat)<div class="adc-galat">{{ $log->galat }}</div>@endif
            </td>
          </tr>
        @empty
          <tr><td colspan="6">Belum ada putaran pengambilan yang tercatat.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</section>
