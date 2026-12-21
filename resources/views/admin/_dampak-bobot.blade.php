{{-- Dampak bobot skor (belum disimpan). Dipakai pratinjau langsung (/admin/bobot-skor/pratinjau) dan hasil tombol penilaian autonomus. --}}
@php
  $namaBobot = ['narasi' => 'Narasi postingan negatif', 'komentar' => 'Komentar negatif', 'share' => 'Interaksi', 'tayangan' => 'Tayangan'];
  $artiBobot = [
    'narasi' => 'postingan yang isinya bernada negatif',
    'komentar' => 'postingan yang banyak dikomentari negatif oleh warga',
    'share' => 'postingan negatif yang interaksinya besar',
    'tayangan' => 'postingan negatif yang banyak dilihat',
  ];
  $labelLevel = ['kritis' => 'Kritis', 'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'];
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $tetap = $dampak['total'] - $dampak['naik'] - $dampak['turun'];
  $bergeser = $dampak['total'] > 0 ? ($dampak['naik'] + $dampak['turun']) / $dampak['total'] * 100 : 0;
  $genting = fn (string $kunci) => $dampak[$kunci]['kritis'] + $dampak[$kunci]['tinggi'];
  $selisihGenting = $genting('sesudah') - $genting('sebelum');
  $ubahBobot = collect($dampak['bobot_baru'])->map(fn ($v, $k) => $v - ($dampak['bobot_lama'][$k] ?? $v))->filter();

  // Hal yang perlu ditimbang, dihitung dari angka di atas supaya pembahasan berangkat dari data yang sama.
  $timbang = [];
  if ($selisihGenting > 0) {
    $timbang[] = 'Sentimen Tinggi dan Kritis bertambah '.$angka($selisihGenting).'. Polda menerima lebih banyak notifikasi dan antrean verifikasi lebih panjang.';
  } elseif ($selisihGenting < 0) {
    $timbang[] = $angka(-$selisihGenting).' sentimen keluar dari Tinggi atau Kritis. Periksa contohnya di bawah. Kalau ada yang seharusnya tetap ditangani cepat, bobot ini terlalu longgar.';
  } else {
    $timbang[] = 'Jumlah sentimen Tinggi dan Kritis tidak berubah, jadi beban penanganan Polda tetap sama.';
  }
  if ($dampak['total'] > 0 && $bergeser < 1) {
    $timbang[] = 'Hanya '.number_format($bergeser, 1, ',', '.').'% sentimen yang berubah level. Dampaknya kecil. Cukup bahas alasan memilih indikatornya.';
  }
  foreach ($dampak['bobot_baru'] as $k => $v) {
    if ($v >= 50) { $timbang[] = ($namaBobot[$k] ?? $k).' memegang '.$v.'% skor. Satu indikator ini saja menentukan separuh lebih level sentimen.'; }
    if ($v === 0) { $timbang[] = ($namaBobot[$k] ?? $k).' tidak dihitung sama sekali.'; }
  }
@endphp
<div class="bobot-dampak" role="status" aria-live="polite">
  <div class="bobot-dampak-kepala">
    <h4>Dampak jika disimpan</h4>
    <span class="bobot-label">Belum disimpan</span>
  </div>

  @if ($ubahBobot->isEmpty())
    <p class="bobot-sama">Bobot ini sama dengan yang berlaku sekarang. Ubah salah satu angka untuk melihat dampaknya.</p>
  @else
    <div class="bobot-angka">
      <div class="is-naik{{ $dampak['naik'] ? ' is-ada' : '' }}"><b>{{ $angka($dampak['naik']) }}</b><span>sentimen naik level</span></div>
      <div class="is-turun{{ $dampak['turun'] ? ' is-ada' : '' }}"><b>{{ $angka($dampak['turun']) }}</b><span>sentimen turun level</span></div>
      <div><b>{{ $angka($tetap) }}</b><span>tetap</span></div>
    </div>

    <h5>Yang diubah</h5>
    <ul class="bobot-ubah">
      @foreach ($ubahBobot as $k => $d)
        <li><b>{{ $namaBobot[$k] ?? $k }} {{ $dampak['bobot_lama'][$k] }}% jadi {{ $dampak['bobot_baru'][$k] }}%</b>
          <span>{{ $d > 0 ? ucfirst($artiBobot[$k] ?? $k).' lebih cepat naik level.' : ucfirst($artiBobot[$k] ?? $k).' kurang berpengaruh pada level.' }}</span></li>
      @endforeach
    </ul>

    <h5>Jumlah sentimen per level</h5>
    <table class="bobot-tabel">
      <thead><tr><th scope="col">Level</th><th scope="col">Sekarang</th><th scope="col">Sesudah</th><th scope="col">Selisih</th></tr></thead>
      <tbody>
        @foreach ($labelLevel as $kode => $nama)
          @php $selisih = $dampak['sesudah'][$kode] - $dampak['sebelum'][$kode]; @endphp
          <tr><th scope="row"><span class="bobot-titik is-{{ $kode }}" aria-hidden="true"></span>{{ $nama }}</th><td>{{ $angka($dampak['sebelum'][$kode]) }}</td><td>{{ $angka($dampak['sesudah'][$kode]) }}</td>
            <td><span class="bobot-selisih {{ $selisih > 0 ? 'is-plus' : ($selisih < 0 ? 'is-minus' : '') }}">{{ $selisih > 0 ? '+' : '' }}{{ $angka($selisih) }}</span></td></tr>
        @endforeach
      </tbody>
    </table>
    @if (! empty($dampak['pindah']))
      <p class="bobot-pindah">Pindah level: @foreach ($dampak['pindah'] as $arah => $n)@php [$dari, $ke] = explode('>', $arah); @endphp<span>{{ $labelLevel[$dari] }} ke {{ $labelLevel[$ke] }}: <b>{{ $angka($n) }}</b></span>@endforeach</p>
    @endif
    @isset($dampak['data_pada'])
      {{-- Dihitung dari bahan yang disiapkan di antrean (BahanBobot); alert sesudah jam ini belum ikut. --}}
      <p class="bobot-pindah">Data sentimen sampai {{ \Illuminate\Support\Carbon::parse($dampak['data_pada'])->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i') }}.</p>
    @endisset

    <h5>Yang perlu dipertimbangkan</h5>
    <ul class="bobot-timbang">@foreach ($timbang as $t)<li>{{ $t }}</li>@endforeach</ul>

    @if (! empty($dampak['contoh']))
      <h5>Contoh sentimen yang berubah</h5>
      <ul class="bobot-contoh">
        @foreach ($dampak['contoh'] as $c)
          <li><a href="/alarm?id={{ $c['id'] }}" target="_blank" rel="noopener">{{ $c['judul'] }}</a>
            <span>{{ $labelLevel[$c['dari']] }} ke {{ $labelLevel[$c['ke']] }} · skor {{ $angka($c['skor_lama']) }}% jadi {{ $angka($c['skor_baru']) }}%</span></li>
        @endforeach
      </ul>
    @endif
  @endif

  <div class="bobot-ai">
    <h5>Penilaian Autonomus</h5>
    @if ($dampak['rekomendasi'])
      <p>{{ $dampak['rekomendasi'] }}</p>
    @elseif (! $dampak['ai_aktif'])
      <p>Autonomus belum diaktifkan, jadi belum ada penilaian. Atur di Sistem › Autonomus.</p>
    @elseif (empty($dampak['langsung']))
      <p>Autonomus tidak menjawab atau kuota hariannya habis. Angka di atas tetap berlaku. Coba lagi nanti.</p>
    @else
      <p>Minta pendapat Autonomus setelah bobotnya pas. Jawabannya sekitar 10 detik.</p>
    @endif
    @if ($ubahBobot->isNotEmpty() && $dampak['ai_aktif'] && ! $dampak['rekomendasi'])
      <button type="submit" form="bobot-form" class="fd-btn fd-btn-outline" formaction="/admin/bobot-skor/dampak" data-bobot-tombol>Minta penilaian Autonomus</button>
    @endif
  </div>
</div>
