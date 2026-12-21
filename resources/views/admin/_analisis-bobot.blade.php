{{-- Analisis bobot yang berlaku, dimuat /admin/bobot-skor/analisis setelah halaman Parameter terbuka (4 Desember 2026). --}}
@php
  $a = $analisis;
  $total = $a['total'];
  $nama = ['narasi' => 'Narasi postingan negatif', 'komentar' => 'Komentar negatif', 'share' => 'Interaksi', 'tayangan' => 'Tayangan'];
  $labelLevel = ['kritis' => 'Kritis', 'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'];
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $porsi = fn ($n) => $total > 0 ? (int) round($n / $total * 100) : 0;
  $palingJarang = collect($a['cakupan'])->filter(fn ($n, $k) => ($sekarang[$k] ?? 0) > 0)->sort()->keys()->first();
@endphp
<div class="bobot-analisis">
  <div class="bobot-dampak-kepala">
    <h4>Keadaan sekarang</h4>
    <span class="bobot-label is-info">Dari {{ $angka($total) }} sentimen</span>
  </div>

  @if ($total === 0)
    <p class="bobot-sama">Belum ada sentimen yang punya postingan, jadi belum ada yang bisa dihitung.</p>
  @else
    <div class="bobot-level-ringkas">
      @foreach ($labelLevel as $kode => $label)
        <div><span class="bobot-titik is-{{ $kode }}" aria-hidden="true"></span>{{ $label }} <b>{{ $angka($a['level'][$kode]) }}</b></div>
      @endforeach
    </div>

    <h5>Indikator yang punya data</h5>
    <table class="bobot-tabel">
      <thead><tr><th scope="col">Indikator</th><th scope="col">Bobot</th><th scope="col">Ada datanya di</th></tr></thead>
      <tbody>
        @foreach ($sekarang as $k => $b)
          <tr>
            <th scope="row">{{ $nama[$k] ?? $k }}</th>
            <td>{{ $b }}%</td>
            <td><span class="bobot-bar" aria-hidden="true"><i style="width:{{ $porsi($a['cakupan'][$k] ?? 0) }}%"></i></span> {{ $angka($a['cakupan'][$k] ?? 0) }} sentimen ({{ $porsi($a['cakupan'][$k] ?? 0) }}%)</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <p class="bobot-catatan">Indikator yang tidak ada datanya tidak dihitung. Bobotnya dibagikan ke indikator lain.@if ($palingJarang) Bobot {{ $nama[$palingJarang] ?? $palingJarang }} hanya berpengaruh pada {{ $porsi($a['cakupan'][$palingJarang]) }}% sentimen.@endif</p>

    @if ($a['hanya_narasi'] > 0)
      <h5>Skor yang tidak terpengaruh bobot</h5>
      <ul class="bobot-timbang">
        <li><b>{{ $angka($a['hanya_narasi']) }} sentimen ({{ $porsi($a['hanya_narasi']) }}%)</b> hanya punya data narasi, jadi skornya 100% dari narasi.</li>
      </ul>
    @endif

    <h5>Coba geser satu bobot</h5>
    <p class="bobot-catatan">Berapa sentimen yang berubah level kalau satu bobot ditambah atau dikurangi 10. Klik kotaknya untuk mencoba angka itu di kiri.</p>
    <table class="bobot-tabel bobot-skenario">
      <thead><tr><th scope="col">Indikator</th><th scope="col">Ditambah 10</th><th scope="col">Dikurangi 10</th></tr></thead>
      <tbody>
        @foreach ($sekarang as $k => $b)
          <tr>
            <th scope="row">{{ $nama[$k] ?? $k }}<small>sekarang {{ $b }}%</small></th>
            @foreach ([10, -10] as $poin)
              @php $s = $a['skenario'][$k.':'.$poin]; @endphp
              <td>
                @if ($s['bisa'])
                  <button type="button" class="bobot-coba" data-bobot-isi="{{ json_encode($s['bobot']) }}">
                    <b>Jadi {{ $s['bobot'][$k] }}%</b>
                    <span>{{ collect([$s['naik'] ? $angka($s['naik']).' sentimen naik' : null, $s['turun'] ? $angka($s['turun']).' sentimen turun' : null])->filter()->implode(', ') ?: 'Tidak ada yang berubah' }}</span>
                  </button>
                @else
                  <span class="bobot-tidak">Sudah {{ $b }}%</span>
                @endif
              </td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
    </table>

    @if ($c = $a['contoh'])
      <h5>Contoh perhitungan</h5>
      <p class="bobot-catatan"><a href="/alarm?id={{ $c['id'] }}" target="_blank" rel="noopener">{{ $c['judul'] ?: 'AL-'.str_pad((string) $c['id'], 6, '0', STR_PAD_LEFT) }}</a></p>
      <table class="bobot-tabel">
        <thead><tr><th scope="col">Indikator</th><th scope="col">Nilai indikator</th><th scope="col">Bobot dipakai</th><th scope="col">Poin</th></tr></thead>
        <tbody>
          @foreach ($sekarang as $k => $b)
            @php $f = $c['faktor'][$k] ?? null; $bp = $c['bobot'][$k] ?? 0; @endphp
            <tr>
              <th scope="row">{{ $nama[$k] ?? $k }}</th>
              <td>{{ $f === null ? 'tanpa data' : number_format($f * 100, 0, ',', '.').'%' }}</td>
              <td>{{ number_format($bp * 100, 0, ',', '.') }}%@if ($f !== null && round($bp * 100) !== (float) $b) <small>(aslinya {{ $b }}%)</small>@endif</td>
              <td>{{ $f === null ? '–' : number_format($bp * $f * 100, 1, ',', '.') }}</td>
            </tr>
          @endforeach
          <tr class="bobot-jumlah-baris"><th scope="row" colspan="3">Skor Potensi Viral</th><td>{{ number_format($c['skor'], 0, ',', '.') }}%</td></tr>
        </tbody>
      </table>
      <p class="bobot-catatan">Skor {{ number_format($c['skor'], 0, ',', '.') }}%, levelnya {{ $labelLevel[$c['level']] }}. {{ \App\Services\Ews\LevelOtomatis::keteranganPeringkat() }}</p>
    @endif
  @endif
</div>
