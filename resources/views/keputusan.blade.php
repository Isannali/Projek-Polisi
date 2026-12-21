@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Penunjang keputusan')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
<link rel="stylesheet" href="/assets/css/evaluasi-c.css?v={{ filemtime(public_path('assets/css/evaluasi-c.css')) }}">
@endpush

@section('isi')
{{-- Susunan sama dengan /ringkasan (gaya di partials.gaya-rk): baris angka, lalu kurva | pilihan kurva | per Polda.
     Tabel panjang ada di dialog "Rincian data". Datanya semua Polda; halaman ini hanya untuk Mabes. --}}
@php
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $des = fn ($n, $d = 1) => number_format((float) $n, $d, ',', '.');
  $labelNilai = ['berhasil' => 'Berhasil', 'gagal' => 'Gagal', 'dimaklumi' => 'Dimaklumi', 'netral' => 'Tidak dihitung', 'berjalan' => 'Berjalan'];
  $warnaNilai = ['berhasil' => '#16A34A', 'gagal' => '#DC2626', 'berjalan' => '#2563EB', 'dimaklumi' => '#94A3B8', 'netral' => '#CBD5E1'];
  $waktu = fn ($t) => \Illuminate\Support\Carbon::parse($t)->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i');
  $url = fn (?int $isu = null) => '/keputusan?hari='.$hari.($isu ? '&isu='.$isu.'#rk-grafik' : '');
  $dinilai = array_sum(array_intersect_key($total, $labelNilai));
  $tepat = array_sum(array_column($akurasi['level'], 'tepat'));
  $persen = fn (array $b) => ($b['tepat'] + $b['salah']) > 0 ? number_format($b['tepat'] / ($b['tepat'] + $b['salah']) * 100, 0, ',', '.').'%' : '—';
  $poldaAda = collect($polda)->filter(fn ($b) => array_sum(array_slice($b, 1)) > 0)->sortByDesc(fn ($b) => [$b['gagal'], $b['kritis']])->values();
  $poldaTepat = collect($akurasi['polda'])->sortBy(fn ($b) => [$b['tepat'] / ($b['tepat'] + $b['salah']), -$b['salah']])->values();
  $kritisTeratas = collect($polda)->sortByDesc('kritis')->first();
  $putusan = $grafik['putusan'];
  $nomorAlert = fn ($isu) => 'AL-'.str_pad((string) $isu->id, 6, '0', STR_PAD_LEFT);
  // Daftar respon dibuka lebih dulu bila tidak ada prakiraan naik, atau alert terpilih datang dari daftar respon.
  $dariNaik = $terpilih && in_array($terpilih->id, array_map(fn ($n) => $n['isu']->id, $naik), true);
  $bukaTiket = $naik === [] || ($terpilih && ! $dariNaik && $nilaiTerpilih);
@endphp
@include('partials.gaya-rk')

<div class="rk-layar">
  <div class="rk-angka">
    <section class="fd-card rk-kartu" aria-labelledby="kp-kritis">
      <div class="rk-kepala">
        <h2 id="kp-kritis">Kritis</h2>
        <div class="rk-pilih" role="group" aria-label="Periode, hari terakhir">
          @foreach ([7, 30, 90] as $pilihan)<a href="/keputusan?hari={{ $pilihan }}" aria-label="{{ $pilihan }} hari terakhir" @if ($hari === $pilihan) aria-current="true" @endif><span>{{ $pilihan }}</span></a>@endforeach
        </div>
      </div>
      <p class="rk-nilai"><b>{{ $angka($total['kritis']) }}</b><span>sentimen mencapai Kritis dalam {{ $hari }} hari terakhir</span></p>
      <p class="rk-kecil">@if ($total['kritis'] > 0 && $kritisTeratas['kritis'] > 0)Terbanyak: {{ $kritisTeratas['nama'] }} ({{ $angka($kritisTeratas['kritis']) }}).@elseif ($total['kritis'] > 0)Semuanya ditangani Mabes (semua wilayah).@else Tidak ada sentimen yang mencapai Kritis.@endif</p>
    </section>

    <section class="fd-card rk-kartu" aria-labelledby="kp-hasil">
      <div class="rk-kepala"><h2 id="kp-hasil">Hasil penanganan</h2><button type="button" class="rk-teks" data-rk-rinci>Rincian</button></div>
      <p class="rk-nilai"><b>{{ $angka($dinilai) }}</b><span>tiket dari sentimen, {{ $hari }} hari terakhir</span></p>
      @if ($dinilai === 0)
        <p class="rk-kecil">Belum ada tiket dari sentimen pada periode ini.</p>
      @else
        <div class="rk-tumpuk" aria-hidden="true">
          @foreach ($warnaNilai as $kunci => $warna)@if ($total[$kunci] > 0)<i style="width:{{ round($total[$kunci] / $dinilai * 100, 2) }}%;background:{{ $warna }}"></i>@endif @endforeach
        </div>
        <p class="rk-legenda">
          @foreach ($warnaNilai as $kunci => $warna)@if ($total[$kunci] > 0 || in_array($kunci, ['berhasil', 'gagal'], true))<span><i style="background:{{ $warna }}"></i><b>{{ $angka($total[$kunci]) }}</b> {{ $labelNilai[$kunci] }}</span>@endif @endforeach
        </p>
      @endif
    </section>

    <section class="fd-card rk-kartu" aria-labelledby="kp-tepat">
      <div class="rk-kepala"><h2 id="kp-tepat">Ketepatan level</h2><button type="button" class="rk-teks" data-rk-rinci="kp-akurasi">Rincian</button></div>
      @if ($akurasi['diputus'] === 0)
        <p class="rk-nilai"><b>—</b><span>belum ada sentimen yang diperiksa operator pada periode ini</span></p>
      @else
        <p class="rk-nilai"><b>{{ $persen(['tepat' => $tepat, 'salah' => $akurasi['diputus'] - $tepat]) }}</b><span>dari {{ $angka($akurasi['diputus']) }} keputusan operator</span></p>
        <div class="rk-tumpuk" aria-hidden="true">
          @if ($tepat > 0)<i style="width:{{ round($tepat / $akurasi['diputus'] * 100, 2) }}%;background:#16A34A"></i>@endif
          @if ($akurasi['diputus'] > $tepat)<i style="width:{{ round(($akurasi['diputus'] - $tepat) / $akurasi['diputus'] * 100, 2) }}%;background:#DC2626"></i>@endif
        </div>
        <p class="rk-legenda">
          <span><i style="background:#16A34A"></i><b>{{ $angka($tepat) }}</b> Dikirim</span>
          <span><i style="background:#DC2626"></i><b>{{ $angka($akurasi['diputus'] - $tepat) }}</b> Tidak relevan</span>
          <span><b>{{ $angka($akurasi['terlewat']) }}</b> hampir terlewat</span>
        </p>
      @endif
    </section>

    <section class="fd-card rk-kartu" aria-labelledby="kp-naik">
      <div class="rk-kepala"><h2 id="kp-naik">Akan naik</h2><button type="button" class="rk-teks" data-rk-rinci="kp-bacaan">Penjelasan mesin</button></div>
      {{-- LacakLevel::akanNaik() memeriksa paling banyak 20 alert tercepat. --}}
      <p class="rk-nilai {{ $naik !== [] ? 'is-naik' : '' }}"><b>{{ count($naik) }}</b><span>sentimen diperkirakan naik level dalam 24 jam, dari 20 yang naiknya paling cepat</span></p>
      <p class="rk-kecil">@if ($naik !== [])Tercepat: ke {{ $naik[0]['ke']->label() }} dalam sekitar {{ $naik[0]['jam'] }} jam, {{ $naik[0]['polda'] }}.@else Perkiraan dibuat dari riwayat skor 24 jam terakhir, diteruskan lurus ke depan.@endif</p>
    </section>
  </div>

  <div class="rk-utama">
    {{-- Bawaan: kurva gabungan semua alert semua Polda. Kurva satu alert dibuka lewat daftar di sebelahnya (?isu=). --}}
    <section class="rk-kendali" id="rk-grafik" aria-labelledby="rk-grafik-judul">
      @if ($terpilih)
      <div class="rk-kendali-kepala">
        <p class="rk-eyebrow">Riwayat level: {{ $nomorAlert($terpilih) }} · {{ $terpilih->satuanWilayah?->nama ?? 'Mabes · semua wilayah' }}</p>
        <a class="rk-pil" href="{{ $url() }}">Grafik gabungan</a>
      </div>
      @endif
      <h2 id="rk-grafik-judul" title="{{ $terpilih?->judul() }}">{{ $terpilih ? $terpilih->judul() : 'Grafik gabungan sentimen Tinggi/Kritis dan perkiraannya' }}</h2>
      <p class="rk-putus"><b class="rk-putusan is-{{ $putusan['kode'] }}">{{ $putusan['label'] }}</b><span>Saran sistem · {{ $putusan['fase'] }}</span></p>
      @include('partials.grafik-jejak', ['gelap' => false, 'gjLevel' => $terpilih?->level?->value, 'tanpaCerita' => true, 'gjLebar' => 500, 'gjTinggi' => 230])
      @if ($terpilih)
        <div class="rk-kaki">
          @if ($nilaiTerpilih)
            <p class="rk-jejak">Level sejak tiket dibuat:
              @foreach (collect([$nilaiTerpilih['awal'], $nilaiTerpilih['puncak'], $nilaiTerpilih['akhir']])->unique()->values() as $i => $lv)@if ($i > 0)<span aria-hidden="true">→</span>@endif<span class="badge {{ $lv->kelasBadge() }}">{{ $lv->label() }}</span>@endforeach
              <b>· {{ $labelNilai[$nilaiTerpilih['nilai']] }}</b>
            </p>
          @else
            <p class="rk-jejak">Belum punya tiket pada periode ini, jadi hasil penanganan belum dinilai.</p>
          @endif
          <a href="/alarm?id={{ $terpilih->id }}">Buka sentimen ini →</a>
        </div>
      @endif
    </section>

    <section class="fd-card rk-kartu rk-dahulu rk-tukar" aria-labelledby="kp-pilih">
      <div class="rk-kepala">
        <h2 id="kp-pilih">Grafik</h2>
        <div class="rk-pilih" role="radiogroup" aria-label="Daftar yang ditampilkan">
          <label><input type="radio" name="kp-daftar" value="a" @checked(! $bukaTiket)><span>Akan naik</span></label>
          <label><input type="radio" name="kp-daftar" value="b" @checked($bukaTiket)><span>Tiket</span></label>
        </div>
      </div>
      <div class="rk-sebaran-isi" data-rk-isi="a">
        @if ($naik === [])
          <p class="rk-kecil">Belum ada sentimen yang diperkirakan naik level. Perkiraan butuh paling sedikit dua catatan skor yang berjarak satu jam.</p>
        @else
          <ol class="rk-saw rk-gulir">
            @foreach ($naik as $i => $n)
              @php $dipilih = $n['isu']->id === $terpilih?->id; @endphp
              <li>
                <a class="rk-saw-baris{{ $dipilih ? ' is-dipilih' : '' }}" href="{{ $url($n['isu']->id) }}" @if ($dipilih) aria-current="true" @endif>
                  <span class="rk-saw-no">{{ $i + 1 }}</span>
                  <span class="rk-saw-isi"><b>{{ \Illuminate\Support\Str::limit($n['judul'], 90) }}</b><small><span class="badge {{ $n['isu']->level->kelasBadge() }}">{{ $n['isu']->level->label() }}</span> ke {{ $n['ke']->label() }} sekitar {{ $n['jam'] }} jam lagi · {{ $n['polda'] }} · +{{ $des($n['per_jam']) }} poin per jam</small></span>
                </a>
              </li>
            @endforeach
          </ol>
        @endif
      </div>
      <div class="rk-sebaran-isi" data-rk-isi="b">
        @if ($tiket === [])
          <p class="rk-kecil">Belum ada tiket dari sentimen pada periode ini.</p>
        @else
          <ol class="rk-saw rk-gulir">
            @foreach ($tiket as $b)
              @php $dipilih = $b['tiket']->isu_id === $terpilih?->id; @endphp
              <li>
                <a class="rk-saw-baris{{ $dipilih ? ' is-dipilih' : '' }}" href="{{ $url($b['tiket']->isu_id) }}" @if ($dipilih) aria-current="true" @endif>
                  <span class="rk-saw-no rk-kecil" aria-hidden="true"><i style="margin:0;background:{{ $warnaNilai[$b['nilai']] }}"></i></span>
                  <span class="rk-saw-isi"><b>{{ $b['tiket']->nomor }} · {{ $labelNilai[$b['nilai']] }}</b><small>@foreach (collect([$b['awal'], $b['puncak'], $b['akhir']])->unique()->values() as $j => $lv)@if ($j > 0) → @endif<span class="badge {{ $lv->kelasBadge() }}">{{ $lv->label() }}</span>@endforeach · {{ $b['polda'] }}</small></span>
                </a>
              </li>
            @endforeach
          </ol>
        @endif
      </div>
    </section>

    <section class="fd-card rk-kartu rk-sebaran rk-tukar" aria-labelledby="kp-polda">
      <div class="rk-kepala">
        <h2 id="kp-polda">Per Polda</h2>
        <div class="rk-pilih" role="radiogroup" aria-label="Angka per Polda">
          <label><input type="radio" name="kp-polda" value="a" checked><span>Hasil</span></label>
          <label><input type="radio" name="kp-polda" value="b"><span>Ketepatan</span></label>
        </div>
      </div>
      <div class="rk-sebaran-isi" data-rk-isi="a">
        @if ($poldaAda->isEmpty())
          <p class="rk-kecil">Belum ada Polda dengan tiket dari sentimen atau sentimen Kritis pada periode ini.</p>
        @else
          <div class="rk-gulir" role="region" aria-label="Hasil penanganan tiap Polda" tabindex="0">
            <table class="ev-tabel ev-tabel-kecil">
              <thead><tr><th scope="col">Polda</th><th scope="col" class="num">Kritis</th><th scope="col" class="num">Berhasil</th><th scope="col" class="num">Gagal</th></tr></thead>
              <tbody>
                @foreach ($poldaAda as $b)
                  <tr><td>{{ $b['nama'] }}</td><td class="num">{{ $angka($b['kritis']) }}</td><td class="num">{{ $angka($b['berhasil']) }}</td><td class="num">{{ $angka($b['gagal']) }}</td></tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <p class="rk-kecil">Gagal terbanyak dulu. {{ count($polda) - $poldaAda->count() }} Polda lain belum punya datanya.</p>
        @endif
      </div>
      <div class="rk-sebaran-isi" data-rk-isi="b">
        @if ($poldaTepat->isEmpty())
          <p class="rk-kecil">Belum ada sentimen yang diperiksa operator pada periode ini.</p>
        @else
          <div class="rk-gulir" role="region" aria-label="Ketepatan level tiap Polda" tabindex="0">
            @foreach ($poldaTepat as $b)
              <div class="fd-bars rk-bars"><span>{{ $b['nama'] }}</span><span class="fd-meter" aria-hidden="true"><i style="width:{{ round($b['tepat'] / ($b['tepat'] + $b['salah']) * 100) }}%"></i></span><b class="fd-n">{{ $persen($b) }}</b></div>
            @endforeach
          </div>
          <p class="rk-kecil">Persen sentimen yang dikirim dari semua yang diperiksa operator, terendah dulu.</p>
        @endif
      </div>
    </section>
  </div>
</div>

<dialog class="rk-dialog" id="rk-rinci" aria-labelledby="rk-rinci-judul">
  <div class="rk-dialog-kepala"><h2 id="rk-rinci-judul">Rincian data <small style="display:block;font-size:13px;font-weight:500;color:var(--fd-muted)">{{ $hari }} hari terakhir, semua Polda</small></h2><form method="dialog"><button class="fd-btn-outline">Tutup</button></form></div>

  <section class="fd-card ev-kartu" id="kp-bacaan" aria-labelledby="kp-bacaan-judul">
    <div class="ev-kepala"><h2 id="kp-bacaan-judul">Penjelasan dari Autonomus</h2></div>
    {{-- Dialog menutupi pesan di kepala halaman, jadi hasil permintaan bacaan diulang di sini. --}}
    @if (session('status'))<p class="ev-kosong" role="status">{{ session('status') }}</p>@endif
    @if ($bacaan)
      <p style="margin:0;white-space:pre-line;max-width:80ch">{{ $bacaan['teks'] }}</p>
      <p class="ev-sub">Dibuat {{ $waktu($bacaan['pada']) }} {{ \App\Support\Zona::label() }} dari angka di halaman ini. Periksa angkanya sebelum mengambil keputusan.</p>
    @else
      <p class="ev-kosong">Belum ada penjelasan untuk periode ini. Angka dan perkiraan dihitung sistem dan tidak bergantung pada mesin autonomus.</p>
    @endif
    @if ($aiAktif)
      <form method="post" action="{{ route('keputusan.bacaan') }}">
        @csrf
        <input type="hidden" name="hari" value="{{ $hari }}">
        <button type="submit" class="fd-btn fd-btn-outline">{{ $bacaan ? 'Perbarui penjelasan' : 'Buat penjelasan' }}</button>
      </form>
    @else
      <p class="ev-sub">Mesin autonomus belum aktif, jadi penjelasan tidak bisa dibuat.</p>
    @endif
  </section>

  @if ($grafik['titik']->count() >= 2)
  <section class="fd-card ev-kartu" aria-labelledby="kp-cerita">
    <div class="ev-kepala"><h2 id="kp-cerita">Arti grafik{{ $terpilih ? ' '.$nomorAlert($terpilih) : ' gabungan' }}</h2></div>
    <ul style="margin:0;padding-left:20px">@foreach ($grafik['cerita'] as $kalimat)<li>{{ $kalimat }}</li>@endforeach</ul>
    @if ($terpilih)
      <div class="ev-tabel-wrap">
        <table class="ev-tabel">
          <thead><tr><th scope="col">Waktu ({{ \App\Support\Zona::label() }})</th><th scope="col">Level</th><th scope="col" class="num">Skor</th></tr></thead>
          <tbody>
            @foreach ($grafik['titik']->reverse()->take(12) as $t)
              <tr><td data-label="Waktu">{{ $waktu($t->pada) }}</td><td data-label="Level"><span class="badge {{ \App\Enums\LevelIsu::from($t->level)->kelasBadge() }}">{{ \App\Enums\LevelIsu::from($t->level)->label() }}</span></td><td data-label="Skor" class="num">{{ number_format($t->skor, 0, ',', '.') }}%</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
  @endif

  <section class="fd-card ev-kartu" id="kp-akurasi" aria-labelledby="kp-akurasi-judul">
    <div class="ev-kepala"><h2 id="kp-akurasi-judul">Ketepatan level otomatis</h2></div>
    <p class="ev-sub">Diukur dari keputusan operator pada periode ini: sentimen yang <b>dikirim</b> sebagai peringatan dini dihitung tepat, yang ditandai <b>tidak relevan</b> dihitung salah. Sentimen yang belum diperiksa tidak ikut dihitung.</p>
    @if ($akurasi['diputus'] === 0)
      <p class="ev-kosong">Belum ada sentimen yang diperiksa operator pada periode ini, jadi ketepatan belum bisa dihitung.</p>
    @else
      <div class="ev-tabel-wrap">
        <table class="ev-tabel">
          <thead><tr><th scope="col">Level dari sistem</th><th scope="col" class="num">Diperiksa operator</th><th scope="col" class="num">Dikirim</th><th scope="col" class="num">Tidak relevan</th><th scope="col" class="num">Ketepatan</th></tr></thead>
          <tbody>
            @foreach ($akurasi['level'] as $kode => $b)
              <tr><td data-label="Level dari sistem">{{ \App\Enums\LevelIsu::from($kode)->label() }}</td><td data-label="Diperiksa operator" class="num">{{ $angka($b['tepat'] + $b['salah']) }}</td><td data-label="Dikirim" class="num">{{ $angka($b['tepat']) }}</td><td data-label="Tidak relevan" class="num">{{ $angka($b['salah']) }}</td><td data-label="Ketepatan" class="num">{{ $persen($b) }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p class="ev-sub">{{ $angka($akurasi['terlewat']) }} sentimen dikirim operator padahal sistem menilainya Rendah. Itu yang hampir terlewat. Kalau ketepatan di level Kritis atau Tinggi rendah, artinya sistem terlalu mudah menaikkan level.</p>
      <div class="ev-tabel-wrap">
        <table class="ev-tabel">
          <thead><tr><th scope="col">Polda</th><th scope="col" class="num">Diperiksa operator</th><th scope="col" class="num">Tidak relevan</th><th scope="col" class="num">Ketepatan</th></tr></thead>
          <tbody>
            @foreach ($poldaTepat as $b)
              <tr><td data-label="Polda">{{ $b['nama'] }}</td><td data-label="Diperiksa operator" class="num">{{ $angka($b['tepat'] + $b['salah']) }}</td><td data-label="Tidak relevan" class="num">{{ $angka($b['salah']) }}</td><td data-label="Ketepatan" class="num">{{ $persen($b) }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>

  <section class="fd-card ev-kartu" aria-labelledby="kp-polda-rinci">
    <div class="ev-kepala"><h2 id="kp-polda-rinci">Hasil penanganan per Polda</h2></div>
    <p class="ev-sub">@include('partials.aturan-hasil')</p>
    <div class="ev-tabel-wrap">
      <table class="ev-tabel">
        <thead><tr><th scope="col">Polda</th><th scope="col" class="num">Mencapai Kritis</th><th scope="col" class="num">Berhasil</th><th scope="col" class="num">Gagal</th><th scope="col" class="num">Dimaklumi</th><th scope="col" class="num">Tidak dihitung</th><th scope="col" class="num">Berjalan</th></tr></thead>
        <tbody>
          @foreach ($poldaAda as $b)
            <tr>
              <td data-label="Polda">{{ $b['nama'] }}</td>
              @foreach (['kritis', 'berhasil', 'gagal', 'dimaklumi', 'netral', 'berjalan'] as $kunci)
                <td data-label="{{ $kunci === 'kritis' ? 'Mencapai Kritis' : $labelNilai[$kunci] }}" class="num">{{ $angka($b[$kunci]) }}</td>
              @endforeach
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <p class="ev-sub">{{ count($polda) - $poldaAda->count() }} Polda lain belum punya tiket dari sentimen atau sentimen Kritis pada periode ini.</p>
  </section>

  <section class="fd-card ev-kartu" aria-labelledby="kp-tiket">
    <div class="ev-kepala"><h2 id="kp-tiket">Tiket yang dilacak</h2></div>
    <p class="ev-sub">Paling banyak 100 tiket terbaru yang berasal dari sentimen. Riwayat level baru dicatat sejak fitur ini dipasang. Tiket yang lebih lama dinilai dari level sentimen sekarang.</p>
    @if ($tiket === [])
      <p class="ev-kosong">Belum ada tiket dari sentimen pada periode ini.</p>
    @else
      <div class="ev-tabel-wrap">
        <table class="ev-tabel">
          <thead><tr><th scope="col">Tiket</th><th scope="col">Polda</th><th scope="col">Saat dibuat</th><th scope="col">Puncak</th><th scope="col">Akhir</th><th scope="col">Hasil</th><th scope="col">Riwayat</th></tr></thead>
          <tbody>
            @foreach ($tiket as $b)
              <tr>
                <td data-label="Tiket">@if (isset($tiketTerbuka[$b['tiket']->id]))<a href="/tiket/{{ $b['tiket']->id }}">{{ $b['tiket']->nomor }}</a>@else{{ $b['tiket']->nomor }}@endif</td>
                <td data-label="Polda">{{ $b['polda'] }}</td>
                @foreach (['awal', 'puncak', 'akhir'] as $kunci)
                  <td data-label="{{ ['awal' => 'Saat dibuat', 'puncak' => 'Puncak', 'akhir' => 'Akhir'][$kunci] }}"><span class="badge {{ $b[$kunci]->kelasBadge() }}">{{ $b[$kunci]->label() }}</span></td>
                @endforeach
                <td data-label="Hasil"><b>{{ $labelNilai[$b['nilai']] }}</b></td>
                <td data-label="Riwayat"><a href="{{ $url($b['tiket']->isu_id) }}">Lihat grafik</a></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
</dialog>

@push('skrip')
<script>
  // Tombol di kartu membuka dialog yang sama, langsung ke bagiannya. Setelah bacaan mesin dibuat, dialog dibuka lagi di bagian itu.
  (function () {
    var dialog = document.getElementById('rk-rinci');
    function buka(id) { dialog.showModal(); var tujuan = id && document.getElementById(id); if (tujuan) { tujuan.scrollIntoView(); } }
    document.querySelectorAll('[data-rk-rinci]').forEach(function (tombol) {
      tombol.addEventListener('click', function () { buka(tombol.dataset.rkRinci); });
    });
    @if (session('status')) buka('kp-bacaan'); @endif
  })();
</script>
@endpush
@endsection
