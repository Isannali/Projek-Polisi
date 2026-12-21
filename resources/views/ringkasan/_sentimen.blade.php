{{-- Isi bagian Statistik sentimen di dialog Ringkasan; juga jawaban GET /ringkasan/sentimen (dipasang ulang lewat fetch saat periode diganti). --}}
@php
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $nilai = $sentimen['jumlah'];
  $dinilai = array_sum($nilai);
  $persen = fn (int $n) => $dinilai > 0 ? (int) round($n / $dinilai * 100) : 0;
  $baris = [
    'positif' => ['Positif', '#16A34A', 'Prestasi, keberhasilan, penghargaan, atau apresiasi kepada Polri.'],
    'netral' => ['Netral', '#94A3B8', 'Kegiatan harian Polri apa adanya, atau informasi yang tidak memuji maupun menyudutkan.'],
    'negatif' => ['Negatif', '#DC2626', 'Menyudutkan Polri: hujatan, fitnah, sindiran, tuduhan, keluhan, atau gangguan keamanan berat.'],
  ];
  $urut = ['negatif', 'netral', 'positif']; // urutan dari jam 12
  $geser = 25;
  $beritaTotal = array_sum($sentimen['berita']);
  $rinci = fn (string $k) => $angka($sentimen['berita'][$k]).' berita · '.$angka($nilai[$k] - $sentimen['berita'][$k]).' medsos';
  $pf = $sentimen['platform'] ?? null;
  $qPeriode = http_build_query(['periode' => $sentimen['periode']] + ($sentimen['periode'] === 'rentang' ? ['dari' => $sentimen['dari'], 'sampai' => $sentimen['sampai']] : []));
  $qLegenda = $qPeriode.($pf ? '&'.http_build_query(['platform' => $pf]) : '');
  $namaPf = fn (string $k) => match ($k) { 'lain' => 'Media lain', 'medsos' => 'Media sosial', default => \App\Enums\Platform::label($k) };
  $perPf = $sentimen['per_platform'] ?? [];
  $hitungPf = fn (string $k) => collect($k === '' ? array_keys($perPf) : \App\Enums\Platform::kelompok($k))->sum(fn ($c) => (int) ($perPf[$c] ?? 0));
  // Semua, tiap platform medsos (facebook_group ikut Facebook), lalu Media lain (berita) paling belakang; urutan tetap dan lengkap walau jumlahnya 0 (9 Des 2026).
  $pil = [[null, 'Semua', $hitungPf('')]];
  foreach (array_diff(\App\Enums\Platform::kelompok('medsos'), ['facebook_group']) as $kodePf) {
    $pil[] = [$kodePf, $namaPf($kodePf), $hitungPf($kodePf)];
  }
  $pil[] = ['lain', 'Media lain', $hitungPf('lain')];
  // Ikon wajah sama dengan kartu angka halaman ini.
  $ikon = [
    'negatif' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 16.2c1-1.3 2.2-2 3.5-2s2.5.7 3.5 2"/><path d="M9 9.5h.01M15 9.5h.01"/>',
    'netral' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 15h7M9 9.5h.01M15 9.5h.01"/>',
    'positif' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 14c1 1.3 2.2 2 3.5 2s2.5-.7 3.5-2M9 9.5h.01M15 9.5h.01"/>',
  ];
@endphp
<div class="pc-kepala"><div><h2 id="rk-sentimen-rinci-judul">Statistik sentimen</h2>
  <p>{{ $angka($dinilai) }} postingan bersentimen{{ $pf ? ' dari '.$namaPf($pf) : '' }}, {{ $sentimen['label'] }}: {{ $angka($beritaTotal) }} berita dan {{ $angka($dinilai - $beritaTotal) }} medsos, dari semua sentimen dalam wilayah Anda.</p></div>
  <div class="rk-sen-aksi">
    <small>Diperbarui {{ \App\Support\Zona::waktu(now(), 'H.i') }}</small>
  </div></div>
@if ($hitungPf('') > 0)
  <div class="fd-pills rk-sen-pf" role="group" aria-label="Filter platform">
    @foreach ($pil as [$kodePf, $labelPf, $nPf])
      @php $aktifPf = $pf === $kodePf; @endphp
      <a class="fd-pill{{ $aktifPf ? ' is-aktif' : '' }}" href="/ringkasan/sentimen?{{ $qPeriode.($kodePf ? '&'.http_build_query(['platform' => $kodePf]) : '') }}" data-sen-pf @if ($aktifPf) aria-current="true" @endif>{{ $labelPf }} <span class="fd-n">{{ $angka($nPf) }}</span></a>
    @endforeach
  </div>
@endif
@if ($dinilai === 0)
  <p class="pc-kosong">Belum ada postingan bersentimen pada periode ini.</p>
@else
  <div class="rk-sen-donat-isi">
    <div class="rk-sen-don">
      <svg viewBox="0 0 42 42" role="img" aria-label="Bagian postingan per sentimen">
        <circle cx="21" cy="21" r="15.915" fill="none" stroke="#E8EDF5" stroke-width="5"/>
        @foreach ($urut as $kode)
          @php $bagian = $nilai[$kode] / $dinilai * 100; $isi = round(max(0, $bagian - ($bagian < 100 ? .8 : 0)), 2); @endphp
          @if ($nilai[$kode] > 0)
            <g class="rk-sen-irisan" data-k="{{ $kode }}" data-jumlah="{{ $angka($nilai[$kode]) }}" data-label="{{ $baris[$kode][0] }} ({{ $persen($nilai[$kode]) }}%)" data-rinci="{{ $rinci($kode) }}" tabindex="0">
              <title>{{ $baris[$kode][0] }}: {{ $angka($nilai[$kode]) }} postingan ({{ $persen($nilai[$kode]) }}%), {{ $angka($sentimen['berita'][$kode]) }} berita, {{ $angka($nilai[$kode] - $sentimen['berita'][$kode]) }} medsos</title>
              <circle cx="21" cy="21" r="15.915" fill="none" stroke="{{ $baris[$kode][1] }}" stroke-width="5" stroke-dasharray="{{ $isi }} {{ round(100 - $isi, 2) }}" stroke-dashoffset="{{ round($geser, 2) }}"/>
            </g>
          @endif
          @php $geser -= $bagian; @endphp
        @endforeach
      </svg>
      <p data-sen-tengah><b>{{ $angka($nilai['negatif']) }}</b><span>{{ $baris['negatif'][0] }} ({{ $persen($nilai['negatif']) }}%)</span><small>{{ $rinci('negatif') }}</small></p>
    </div>
    {{-- Baris yang ada isinya bisa diklik: postingannya dimuat ke wadah di bawah donat (periode ikut yang sedang tampil). --}}
    <ul class="rk-sen-leg">
      @foreach ($urut as $kode)
        <li data-k="{{ $kode }}" data-jumlah="{{ $angka($nilai[$kode]) }}" data-label="{{ $baris[$kode][0] }} ({{ $persen($nilai[$kode]) }}%)" data-rinci="{{ $rinci($kode) }}" @if ($nilai[$kode] > 0) data-url="/ringkasan/sentimen/{{ $kode }}?{{ $qLegenda }}" @else tabindex="0" @endif>
          <svg class="rk-sen-ikon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="{{ $baris[$kode][1] }}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ikon[$kode] !!}</svg>
          @if ($nilai[$kode] > 0)<button type="button" class="nm" aria-expanded="false" aria-controls="rk-sen-daftar" title="Lihat postingan {{ $kode }}">{{ $baris[$kode][0] }}</button>@else<span class="nm">{{ $baris[$kode][0] }}</span>@endif<b class="num">{{ $angka($nilai[$kode]) }} <small>({{ $persen($nilai[$kode]) }}%)</small>@if ($nilai[$kode] > 0)<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>@endif</b>
          <span class="cip"><span>{{ $angka($sentimen['berita'][$kode]) }} berita</span><span>{{ $angka($nilai[$kode] - $sentimen['berita'][$kode]) }} medsos</span></span>
          <p>{{ $baris[$kode][2] }}</p>
        </li>
      @endforeach
    </ul>
  </div>
  <div class="rk-sen-daftar" id="rk-sen-daftar" data-sen-daftar aria-live="polite" hidden></div>
@endif
<p class="pc-catatan">Berita = portal media online. Medsos = TikTok, Instagram, Facebook, X, YouTube, Threads.</p>
@if (($sentimen['lain'] ?? 0) > 0)<p class="pc-catatan">Tidak terkait Polri: {{ $angka($sentimen['lain']) }} postingan (tidak masuk persentase).</p>@endif
@if ($sentimen['belum'] > 0)<p class="pc-catatan">Menunggu penilaian Autonomus: {{ $angka($sentimen['belum']) }} postingan (tidak masuk persentase, dinilai otomatis begitu Autonomus tersedia).</p>@endif
@php $maks = max(1, ...array_values($sentimen['level_negatif'])); @endphp
<details class="rk-lipat" data-lipat="level">
  <summary><h3 class="rk-alert-sub">Level postingan negatif</h3><span class="rk-lipat-ring">{{ $angka($nilai['negatif']) }} negatif</span><svg class="rk-lipat-panah" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
  {{-- level_negatif sudah berurut Kritis ke Rendah --}}
  @foreach ($sentimen['level_negatif'] as $kodeLevel => $n)
    @php $l = \App\Enums\LevelIsu::from($kodeLevel); @endphp
    @if ($n > 0)
      <div class="fd-bars rk-bars rk-bars-buka" data-level="{{ $l->value }}" data-url="/ringkasan/sentimen/negatif?level={{ $l->value }}&amp;{{ $qLegenda }}"><button type="button" class="fd-tl" aria-expanded="false" aria-controls="rk-lv-{{ $l->value }}">{{ $l->label() }}<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button><span class="fd-meter" aria-hidden="true"><i style="width:{{ round($n / $maks * 100) }}%;background:{{ $l->warna() }}"></i></span><b class="fd-n">{{ $angka($n) }}</b></div>
      <div class="rk-sen-daftar" id="rk-lv-{{ $l->value }}" data-level-daftar="{{ $l->value }}" aria-live="polite" hidden></div>
    @else
      <div class="fd-bars rk-bars"><span>{{ $l->label() }}</span><span class="fd-meter" aria-hidden="true"><i style="width:0;background:{{ $l->warna() }}"></i></span><b class="fd-n">{{ $angka($n) }}</b></div>
    @endif
  @endforeach
</details>
@php
  // Satu topik bisa di beberapa kolom: dihitung sekali.
  $jmlTopik = collect($sentimen['topik'])->flatten(1)->pluck('kode')->unique()->count();
  // Klik nama topik membuka ringkasan topik (sama dengan kartu Topik teramai); alert tanpa kasus membuka ringkasan alert itu.
  $ringkasTopik = fn (string $k) => str_starts_with($k, 'i') ? '/ringkasan/kasus/'.substr($k, 1) : '/ringkasan/topik/'.$k.'?'.$qPeriode;
  // Bilah komposisi: positif, netral, negatif dari kiri, lebarnya menurut bagian postingan topik itu.
  $bilahKomposisi = function (array $komp) use ($baris) {
    $jml = max(1, array_sum($komp));
    $stop = [];
    $awal = 0;
    foreach ($baris as $k => [, $warna]) {
      $akhir = $awal + $komp[$k] / $jml * 100;
      $stop[] = $warna.' '.round($awal, 1).'% '.round($akhir, 1).'%';
      $awal = $akhir;
    }

    return 'linear-gradient(90deg,'.implode(',', $stop).')';
  };
@endphp
<details class="rk-lipat" data-lipat="topik">
  <summary><h3 class="rk-alert-sub">Topik penyumbang terbanyak per sentimen</h3><span class="rk-lipat-ring">{{ $angka($jmlTopik) }} topik</span><svg class="rk-lipat-panah" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
<div class="rk-sen-topik">
  @foreach ($baris as $kode => [$nama, $warna])
    <div>
      <h4>{{ $nama }}</h4>
      @if ($sentimen['topik'][$kode] === [])
        <p class="pc-kosong">Belum ada topik.</p>
      @else
        <ol class="rk-top">
          @foreach ($sentimen['topik'][$kode] as $i => $t)
            <li><span class="rk-top-no">{{ $i + 1 }}</span><span class="rk-top-nama">@if ($bolehAlarm)<a class="pc-tautan" href="{{ $t['tautan'] }}" data-rk-ringkas="{{ $ringkasTopik($t['kode']) }}">{{ $t['label'] }}</a>@else{{ $t['label'] }}@endif<small>{{ collect($baris)->keys()->filter(fn ($k) => $t['komposisi'][$k] > 0)->map(fn ($k) => $angka($t['komposisi'][$k]).' '.$k)->implode(' · ') }}</small></span><span>@if ($t['level'])<span class="badge {{ $t['level']->kelasBadge() }}">{{ $t['level']->label() }}</span>@endif</span><b>{{ $angka($t['total']) }}</b><i style="background:{{ $bilahKomposisi($t['komposisi']) }}" aria-hidden="true"></i></li>
          @endforeach
        </ol>
      @endif
    </div>
  @endforeach
</div>
</details>

@php $men = $sentimen['mention']; @endphp
<details class="rk-lipat" data-lipat="mention">
  <summary><h3 class="rk-alert-sub">Mention akun resmi</h3><span class="rk-lipat-ring">{{ $angka($men['total']) }} mention</span><svg class="rk-lipat-panah" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
  @include('ringkasan._mention-daftar')
</details>
