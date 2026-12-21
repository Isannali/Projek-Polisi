{{-- Kurva tambahan interaksi untuk satu sentimen, dari riwayat Pantau viral: per hari (7 hari) atau per jam (24 jam), dipilih
     tanpa skrip (10 Des 2026). Aturan status, perkiraan besok, langkah sumbu, dan lengkung disalin dari partials/grafik-tren-topik.blade.php
     supaya angkanya sama dengan grafik Ringkasan. Hari/jam tanpa cek (null) tidak diberi titik dan garisnya terputus. --}}
@php
  // Alert satu postingan: angka saat pertama terlihat, jam terbit, dan angka sekarang tetap ditulis, supaya interaksi sebelum
  // pemantauan tidak hilang dari tampilan walau tidak masuk grafik kenaikan (9 Des 2026).
  $konten = $konten ?? collect();
  if ($konten instanceof \Illuminate\Database\Eloquent\Collection) { $konten->loadMissing('metrik'); }
  $jamZona = fn ($t) => $t->copy()->setTimezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('d M, H.i').' '.\App\Support\Zona::label();
  $awal = null;
  if ($konten->count() === 1) {
      $pos = $konten->first(); $bacaanAwal = $pos->metrik->sortBy('diambil_pada')->first();
      $nAwal = (int) ($bacaanAwal?->engagement ?? $pos->engagement); $nKini = (int) $pos->engagement;
      $awal = 'Pertama terlihat '.$jamZona($bacaanAwal?->diambil_pada ?? $pos->created_at ?? $pos->diambil_pada).' dengan '.number_format($nAwal, 0, ',', '.').' interaksi'
          .' · terbit '.$jamZona($pos->diambil_pada).($nKini !== $nAwal ? ' · sekarang '.number_format($nKini, 0, ',', '.').' interaksi' : '');
  }
  // Slot sebelum postingan pertama kali terlihat memang kosong; yang dihitung "belum dicek" hanya slot sesudahnya.
  $terlihat = $konten->map(fn ($p) => $p->metrik->min('diambil_pada') ?? $p->created_at ?? $p->diambil_pada)->filter()->min();
  $angka = fn (int $v) => number_format($v, 0, ',', '.');
  // Sama dengan saringan PantauViral::jatuhTempo: medsos, terbit kurang dari 7 hari, data tidak diabaikan, tiket belum selesai.
  // shortcut: syaratnya disalin, bukan dipanggil; samakan bila aturan Pantau viral berubah.
  $medsos = $konten->filter(fn ($p) => in_array($p->platform, array_map(fn ($x) => $x->value, \App\Services\Ingesti\PantauViral::PLATFORM), true));
  $muda = $medsos->filter(fn ($p) => $p->diambil_pada?->gte(now()->subDays((int) config('ews.pantau.umur_hari'))));
  $selesai = ($terpilih ?? null) && ($terpilih->status_verifikasi === \App\Enums\StatusVerifikasi::TidakRelevan
      || ($terpilih->tiket()->exists() && ! $terpilih->tiket()->whereNotIn('status', \App\Enums\StatusTiket::nilaiSelesai())->exists()));
  $alasanTidakDicek = $konten->isEmpty() ? null : ($medsos->isEmpty() ? 'Berita online tidak dicek ulang karena tidak punya angka interaksi.'
      : ($muda->isEmpty() ? 'Postingan sudah lebih dari 7 hari sejak terbit, jadi tidak dicek ulang lagi.'
      : ($selesai ? 'Data ini sudah selesai ditangani, jadi postingannya tidak dicek ulang lagi.' : null)));
  $panel = [
      'hari' => ['deret' => $trenIsu ?? [], 'judul' => '7 hari terakhir', 'satu' => 'hari', 'ini' => 'Hari ini',
          'akhir' => fn (string $k) => \Illuminate\Support\Carbon::parse($k, 'Asia/Jakarta')->endOfDay(),
          'label' => fn (string $k) => \Illuminate\Support\Carbon::parse($k)->locale('id')->translatedFormat('d M')],
      'jam' => ['deret' => $trenIsuJam ?? [], 'judul' => '24 jam terakhir', 'satu' => 'jam', 'ini' => 'Jam ini',
          'akhir' => fn (string $k) => \Illuminate\Support\Carbon::parse($k)->endOfHour(),
          'label' => fn (string $k) => \Illuminate\Support\Carbon::parse($k)->setTimezone(\App\Support\Zona::nama())->format('H.i')],
  ];
  $warna = ($terpilih ?? null)?->negatif() ? ['kritis' => '#DC2626', 'tinggi' => '#EA580C', 'sedang' => '#EAB308', 'rendah' => '#16A34A'][$terpilih->level->value] ?? '#64748B' : '#64748B';
  $lengkung = function (array $p): string {
      $d = sprintf('M%.2f %.2f', $p[0][0], $p[0][1]);
      for ($i = 0; $i < count($p) - 1; $i++) {
          $a = $p[max($i - 1, 0)]; $b = $p[$i]; $c = $p[$i + 1]; $e = $p[min($i + 2, count($p) - 1)];
          $y1 = min(100, max(0, $b[1] + ($c[1] - $a[1]) / 6)); $y2 = min(100, max(0, $c[1] - ($e[1] - $b[1]) / 6));
          $d .= sprintf(' C%.2f %.2f %.2f %.2f %.2f %.2f', $b[0] + ($c[0] - $a[0]) / 6, $y1, $c[0] - ($e[0] - $b[0]) / 6, $y2, $c[0], $c[1]);
      }
      return $d;
  };
  $arahStatus = function (array $v): array {
      $kini = (int) end($v); $lalu = (int) $v[count($v) - 2];
      $kode = $lalu === 0 ? ($kini > 0 ? 'panas' : 'stabil') : ($kini > $lalu * 1.1 ? 'panas' : ($kini < $lalu * 0.9 ? 'reda' : 'stabil'));
      $selisih = $kini - $lalu;
      return ['kelas' => 'is-'.$kode, 'label' => ['panas' => 'Memanas', 'reda' => 'Mereda', 'stabil' => 'Stabil'][$kode],
          'alasan' => $selisih > 0 ? '+'.number_format($selisih, 0, ',', '.').' interaksi vs kemarin' : ($selisih < 0 ? '−'.number_format(-$selisih, 0, ',', '.').' interaksi vs kemarin' : 'sama dengan kemarin')];
  };
@endphp
<section class="ews-kurva" aria-labelledby="ews-kurva-judul">
  <div class="ews-kurva-kepala">
    <h3 id="ews-kurva-judul">Tren interaksi</h3>
    <div class="ews-kurva-pilih" role="radiogroup" aria-label="Satuan grafik">
      <label><input type="radio" name="ews-kurva-satuan" value="hari" checked><span>Per hari</span></label>
      <label><input type="radio" name="ews-kurva-satuan" value="jam"><span>Per jam</span></label>
    </div>
  </div>
  @if ($awal)<p class="ews-kurva-awal">{{ $awal }}</p>@endif
  @foreach ($panel as $mode => $pn)
    @php
      $nilai = array_values($pn['deret']);
      $kunciSlot = array_keys($pn['deret']);
      $n = count($nilai);
      $terukur = array_filter($nilai, fn ($v) => $v !== null);
      $kosong = $terukur === [] || max($terukur) === 0;
      // Slot kosong yang berakhir sesudah postingan terlihat = belum dicek ulang di slot itu.
      $belumDicek = $terlihat !== null && collect($kunciSlot)->contains(fn ($k, $j) => $nilai[$j] === null && $pn['akhir']($k)->gte($terlihat));
    @endphp
    <div class="ews-kurva-panel" data-ews-kurva="{{ $mode }}">
      @if ($kosong)
        <p class="ews-kurva-sub"><span>{{ $pn['judul'] }}</span></p>
        <p class="ews-kurva-kosong">Belum ada tambahan interaksi yang terukur dalam {{ $pn['judul'] }}.</p>
      @else
        @php
          // Deret terukur yang berakhir di slot terakhir: dasar status dan perkiraan besok (hanya per hari).
          $ekor = [];
          for ($j = $n - 1; $j >= 0 && $nilai[$j] !== null; $j--) { array_unshift($ekor, (int) $nilai[$j]); }
          $status = $mode === 'hari' && count($ekor) >= 2 ? $arahStatus($ekor) : null;
          $besok = $status ? \App\Support\PerkiraanBesok::dari($ekor) : null;
          $maks = max(4, max($terukur), $besok ?? 0);
          $kasar = $maks / 4; $pangkat = 10 ** floor(log10($kasar));
          $langkah = (int) collect([1, 1.5, 2, 2.5, 3, 4, 5, 6, 7.5, 10])->map(fn ($m) => $m * $pangkat)->first(fn ($v) => $v >= $kasar && fmod($v, 1) == 0);
          $yMaks = $langkah * 4;
          $x = fn (int $j) => 100 * $j / $n;
          $y = fn (float $v) => 100 - 100 * $v / $yMaks;
          // Potongan garis: slot terukur yang berurutan; satu slot terukur sendirian cukup titiknya.
          $potongan = []; $isi = [];
          foreach ($nilai as $j => $v) {
              if ($v === null) { $isi && $potongan[] = $isi; $isi = []; continue; }
              $isi[] = [$x($j), $y((float) $v)];
          }
          $isi && $potongan[] = $isi;
          $xi = round($x($n - 1), 2);
          $puncak = (int) array_search(max($terukur), $nilai, true);
          $yBesok = $besok !== null ? $y((float) $besok) : null;
          $besokDiBawah = $besok !== null && ($yBesok > 80 ? false : ($besok < end($ekor) || $yBesok < 14));
          // Per jam: label tiap 4 jam supaya tidak berdesakan; titik tetap ada di setiap jam yang dicek.
          $tampilLabel = fn (int $j) => $mode === 'hari' || ($n - 1 - $j) % 4 === 0;
        @endphp
        <p class="ews-kurva-sub">
          <span>{{ $pn['judul'] }}</span>
          @if ($status)
            <span class="ews-kurva-st {{ $status['kelas'] }}">{{ $status['label'] }}</span>
            <span class="ews-kurva-alasan">{{ $status['alasan'] }}</span>
          @endif
        </p>
        <div class="ews-kurva-bidang" style="--w:{{ $warna }}">
          <div class="ews-kurva-y" aria-hidden="true">
            @for ($k = 4; $k >= 0; $k--)<span style="top:{{ (4 - $k) * 25 }}%">{{ $angka($k * $langkah) }}</span>@endfor
          </div>
          <div class="ews-kurva-plot">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="Grafik garis tambahan interaksi per {{ $pn['satu'] }} yang terukur, {{ $pn['judul'] }}{{ $besok !== null ? ' dan perkiraan besok' : '' }}">
              <defs><linearGradient id="ews-kurva-g-{{ $mode }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $warna }}" stop-opacity=".3"/><stop offset="1" stop-color="{{ $warna }}" stop-opacity="0"/></linearGradient></defs>
              <rect x="{{ $xi }}" y="0" width="{{ round(100 - $xi, 2) }}" height="100" fill="rgba(30,94,255,.06)"/>
              @for ($k = 0; $k <= 4; $k++)<line class="ews-kurva-grid" x1="0" x2="100" y1="{{ $k * 25 }}" y2="{{ $k * 25 }}" vector-effect="non-scaling-stroke"/>@endfor
              <line class="ews-kurva-hariini" x1="{{ $xi }}" x2="{{ $xi }}" y1="0" y2="100" vector-effect="non-scaling-stroke"/>
              @foreach ($potongan as $p)
                @if (count($p) > 1)
                  @php $d = $lengkung($p); @endphp
                  <path d="{{ $d }} L{{ round(end($p)[0], 2) }} 100 L{{ round($p[0][0], 2) }} 100 Z" fill="url(#ews-kurva-g-{{ $mode }})"/>
                  <path class="ews-kurva-garis" d="{{ $d }}" stroke="{{ $warna }}" vector-effect="non-scaling-stroke"/>
                @endif
              @endforeach
              @if ($besok !== null)
                <path class="ews-kurva-garis ews-kurva-ramalan" d="M{{ $xi }} {{ round($y((float) end($ekor)), 2) }} L100 {{ round($yBesok, 2) }}" stroke="{{ $warna }}" vector-effect="non-scaling-stroke"/>
              @endif
            </svg>
            @foreach ($nilai as $j => $v)
              @continue($v === null)
              <span class="ews-kurva-titik" role="img" style="left:{{ round($x($j), 2) }}%;top:{{ round($y((float) $v), 2) }}%" title="{{ $pn['label']($kunciSlot[$j]) }}: {{ $angka($v) }} interaksi" aria-label="{{ $pn['label']($kunciSlot[$j]) }}: {{ $angka($v) }} interaksi"></span>
            @endforeach
            <span class="ews-kurva-puncak{{ $y((float) $nilai[$puncak]) < 14 ? ' is-bawah' : '' }}{{ $puncak === 0 ? ' is-kiri' : '' }}{{ $puncak === $n - 1 ? ' is-akhir' : '' }}" style="left:{{ round($x($puncak), 2) }}%;top:{{ round($y((float) $nilai[$puncak]), 2) }}%">Puncak {{ $angka($nilai[$puncak]) }}</span>
            @if ($besok !== null)
              <span class="ews-kurva-titik is-ramalan" role="img" style="left:100%;top:{{ round($yBesok, 2) }}%" title="Perkiraan besok: {{ $angka($besok) }} interaksi" aria-label="Perkiraan besok: {{ $angka($besok) }} interaksi"></span>
              <span class="ews-kurva-ramal{{ $besokDiBawah ? ' is-bawah' : '' }}" style="left:100%;top:{{ round($yBesok, 2) }}%">~{{ $angka($besok) }}</span>
            @endif
          </div>
          <div class="ews-kurva-x" aria-hidden="true">
            @foreach ($kunciSlot as $j => $k)
              @continue(! $tampilLabel($j))
              <span style="left:{{ round($x($j), 2) }}%">{{ $j === $n - 1 ? $pn['ini'] : $pn['label']($k) }}</span>
            @endforeach
            @if ($besok !== null)<span style="left:100%">Besok</span>@endif
          </div>
        </div>
      @endif
      @if ($alasanTidakDicek)
        <p class="ews-kurva-kosong">{{ $alasanTidakDicek }}</p>
      @elseif ($belumDicek && ! $kosong)
        <p class="ews-kurva-kosong">Titik yang kosong artinya postingan belum dicek ulang di {{ $pn['satu'] }} itu.</p>
      @endif
    </div>
  @endforeach
</section>
