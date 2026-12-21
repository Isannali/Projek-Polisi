@extends('layouts.app')

@section('judul', $tiket->nomor)
@section('petunjuk', 'Rincian tiket, bukti, dan riwayat penanganannya.')
@section('gaya-c', '1')
@section('kembali', '/tiket')

@push('kepala')
<link rel="stylesheet" href="/assets/css/u-tiket.css?v={{ filemtime(public_path('assets/css/u-tiket.css')) }}">
@endpush
@push('skrip')
<script src="/assets/js/penerima-lembar.js?v={{ filemtime(public_path('assets/js/penerima-lembar.js')) }}" defer></script>
<script src="/assets/js/tab-respond.js?v={{ filemtime(public_path('assets/js/tab-respond.js')) }}" defer></script>
@if ($flyer)<script src="/assets/js/flyer-hoaks.js?v={{ filemtime(public_path('assets/js/flyer-hoaks.js')) }}" defer></script>@endif
@endpush
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/rincian-c.css?v={{ filemtime(public_path('assets/css/rincian-c.css')) }}">
<link rel="stylesheet" href="/assets/css/respond-detail.css?v={{ filemtime(public_path('assets/css/respond-detail.css')) }}">
@if ($flyer)
<link rel="stylesheet" href="/assets/css/p-polres.css?v={{ filemtime(public_path('assets/css/p-polres.css')) }}">
<link rel="stylesheet" href="/assets/css/p-hoaks.css?v={{ filemtime(public_path('assets/css/p-hoaks.css')) }}">
@endif
@endpush

@section('isi')
@php
  $tingkat = strtolower((string) $tiket->tingkat_urgensi);
  $tingkatWarna = ['kritis' => ['#FEE2E2', '#7F1D1D'], 'tinggi' => ['#FFEDD5', '#9A3412'], 'sedang' => ['#FEF9C3', '#854D0E'], 'rendah' => ['#DBEAFE', '#1E3A8A']];
  [$tingkatBg, $tingkatFg] = $tingkatWarna[$tingkat] ?? ['#E2E8F0', '#334155'];
  $labelPlatform = ['tiktok' => 'TikTok', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'facebook_group' => 'Facebook grup', 'youtube' => 'YouTube', 'x' => 'X', 'threads' => 'Threads', 'media_online' => 'Media online'];
  $platform = $tiket->isu?->sumber?->pluck('platform')->filter()->unique()->map(fn ($value) => $labelPlatform[$value] ?? $value)->implode(', ');
  $sumberBukti = ($tiket->isu?->sumber ?? collect())->take(10);
  $laporan = $tiket->hasilCek->last();
  $hasilFinal = in_array($laporan?->hasil, \App\Models\HasilCek::HASIL_FINAL, true);
  $belumTertangani = ! $tiket->status->selesai();
  $kelasTahap = fn (array $t) => $t['selesai'] ? 'done' : ($t['sekarang'] ? 'now' : 'todo');
  $durasiMenit = max(0, (int) $durasiMenit);
  $jam = intdiv($durasiMenit, 60); $menitSisa = $durasiMenit % 60;
  $durasiLabel = \App\Support\Zona::durasi($durasiMenit);
  $slaMenit = $tiket->sla_batas_at ? (int) now()->diffInMinutes($tiket->sla_batas_at, false) : null;
  $slaLewat = $belumTertangani && $slaMenit !== null && $slaMenit < 0;
  $buktiDulu = in_array($tiket->status->value, ['menunggu_validasi', 'dikembalikan'], true); $adaRespons = $tiket->bukti->contains('tahap', 'respons'); $adaSelesai = $tiket->bukti->contains('tahap', 'penyelesaian');
  $fmtPoin = fn (?int $p) => $p === null ? '—' : ($p > 0 ? '+' : '').$p;
  $slaLabel = match (true) {
    $slaLewat && $slaMenit !== null => 'Terlambat penanganan · '.\App\Support\Zona::durasi($slaMenit),
    $tiket->dijeda() => $tiket->labelJeda(),
    $tiket->sla_batas_at !== null => 'Batas respons '.\App\Support\Zona::waktu($tiket->sla_batas_at, 'd M Y, H.i'),
    default => 'Batas respons belum ditetapkan',
  };
  $tombolWa = \App\Support\PesanWa::tombol($tiket, auth()->user());
  $nomorWaTujuan = \App\Support\PesanWa::nomorTujuan($tiket, auth()->user());
  // Satu tindakan menonjol per status; sisanya masuk "Aksi lain".
  $kodeUtama = ($aksi->contains('kode', 'tertangani') || ($tiket->status === \App\Enums\StatusTiket::MenungguValidasi && $aksi->contains('kode', 'dikembalikan'))) ? ['tertangani', 'dikembalikan'] : ($aksi->contains('kode', 'menunggu_validasi') ? ['menunggu_validasi'] : ($tiket->status !== \App\Enums\StatusTiket::Tertangani && $aksi->contains('kode', 'dalam_penanganan') ? ['dalam_penanganan'] : ($aksi->contains('kode', 'terkirim') ? ['terkirim'] : [])));
  $aksiUtama = $aksi->filter(fn ($a) => in_array($a['kode'], $kodeUtama, true))->sortBy(fn ($a) => array_search($a['kode'], $kodeUtama, true))->values();
  $aksiLain = $aksi->reject(fn ($a) => in_array($a['kode'], $kodeUtama, true))->values();
  // Kartu tugas: tahap sekarang, siapa yang harus bertindak, dan sisa waktu penanganan.
  $tahapKini = collect($langkah)->firstWhere('sekarang', true)['label'] ?? ($belumTertangani ? $langkah[0]['label'] : 'Selesai');
  $pelaksana = $tiket->satuanTujuan->nama;
  $alasanKembali = $tiket->status === \App\Enums\StatusTiket::Dikembalikan ? $tiket->statusLog->where('ke', \App\Enums\StatusTiket::Dikembalikan)->last()?->catatan : null;
  $menungguPenerima = $penerimaBelum->isNotEmpty() ? ' Menunggu bukti penyelesaian dari penerima link: '.$penerimaBelum->map->penerima()->join(', ').'.' : '';
  $responsPertama = $tiket->bukti->where('tahap', 'respons')->sortBy('waktu')->first();
  // Polda sudah meneruskan lewat link: yang bekerja penerima link, Polda tinggal memvalidasi.
  $petunjukTeruskan = ! $penerimaTautan ? null : ($tiket->status === \App\Enums\StatusTiket::Dikembalikan
      ? 'Menunggu '.$penerimaTautan.' mengganti foto/tautan atau mengunggah bukti baru lewat link penanganan, lalu menekan "Kirim ulang ke pemeriksa". Setelah itu Polda atau Mabes yang memvalidasi.'
      : 'Menunggu '.$penerimaTautan.' mengirim bukti respons, bukti penyelesaian, dan hasil cek lewat link penanganan. Setelah lengkap, tiket otomatis masuk Validasi. Lalu Polda atau Mabes yang memvalidasi.');
  $giliran = match ($tiket->status) {
    \App\Enums\StatusTiket::Baru => ['Mabes', 'Periksa, lalu kirim tiket ke satuan.'],
    \App\Enums\StatusTiket::Terkirim => [$tiket->satuanTujuan->nama, 'Mulai penanganan sebelum batas respons.'],
    \App\Enums\StatusTiket::DalamPenanganan, \App\Enums\StatusTiket::KonfirmasiLapangan => [$petunjukTeruskan ? $penerimaTautan : $pelaksana, $petunjukTeruskan ?? $petunjukPolda ?? 'Tangani, unggah bukti, lalu ajukan validasi.'.$menungguPenerima],
    \App\Enums\StatusTiket::Dikembalikan => [$petunjukTeruskan ? $penerimaTautan : $pelaksana, ($alasanKembali ? 'Dikembalikan pemeriksa: '.rtrim($alasanKembali, ' .').'. ' : '').($petunjukTeruskan ?? $petunjukPolda ?? 'Lengkapi bukti, lalu ajukan validasi lagi.'.$menungguPenerima)],
    \App\Enums\StatusTiket::MenungguValidasi => [$tiket->satuanTujuan->jenis === 'polda' ? ($validasiMabes ? 'Mabes' : $tiket->satuanTujuan->nama.' atau Mabes') : 'Validator', 'Periksa bukti, lalu tutup atau kembalikan tiket.'],
    \App\Enums\StatusTiket::ButuhInfo => [$tiket->satuanTujuan->nama, 'Lengkapi informasi, lalu lanjutkan penanganan.'],
    default => ['Tidak ada', 'Tiket sudah '.mb_strtolower($tiket->status->label()).'.'],
  };
  // Batas penanganan hanya untuk respons awal; setelah respons masuk, hitung mundur tidak relevan lagi.
  $sisaSla = match (true) {
    ! $belumTertangani => [$durasiLabel, 'dari ditugaskan sampai diajukan, tanpa masa menunggu validasi'],
    $responsPertama !== null => ['Respons sudah diberikan', \App\Support\Zona::waktu($responsPertama->waktu, 'd M, H.i')],
    $tiket->dijeda() => ['Dijeda', trim(explode(' · ', $tiket->labelJeda())[1])],
    $slaMenit === null => ['—', 'Batas respons belum ditetapkan'],
    $slaLewat => [\App\Support\Zona::durasi($slaMenit, true), 'Batas '.\App\Support\Zona::waktu($tiket->sla_batas_at, 'd M, H.i')],
    default => [\App\Support\Zona::durasi($slaMenit), 'Batas '.\App\Support\Zona::waktu($tiket->sla_batas_at, 'd M, H.i')],
  };
  // Galat formulir tampil di samping bidangnya; panel lipat yang memuatnya dibuka.
  $galat = fn (string ...$kunci) => collect($kunci)->map(fn ($k) => $errors->first($k))->filter()->unique()->implode(' ');
  $kodeGagal = old('ke');
  $galatAlih = $errors->hasAny(['satuan_tujuan_id', 'alasan', 'alihkan']);
  $galatMintaAlih = $errors->hasAny(['alasan_alih', 'usul_satuan_id', 'minta_alih']);
  $galatKembalikan = $errors->hasAny(['alasan_kembali', 'kembalikan_polda']);
  $adaTindakanLain = $tombolWa || $aksiLain->isNotEmpty()
    || ($belumTertangani && auth()->user()->punyaHak(\App\Enums\Hak::MenuEskalasi));
  // Tab bagian respon (hanya tampilan). Tab yang terbuka saat halaman dimuat.
  $adaDisposisi = $bolehDisposisi || $tiket->disposisi->whereNull('dicabut_pada')->isNotEmpty();
  $tabAwal = match (true) {
    $adaDisposisi && (session('link_baru') || session('link_baru_daftar')) => 'disposisi',
    $buktiDulu || session('tab_bukti') || old('tahap') !== null || session('draf') !== null || session('draf_info') !== null => 'bukti',
    $adaDisposisi && $belumTertangani => 'disposisi',
    default => 'kasus',
  };
@endphp
<div class="tk-detail-ref">
  <section class="tk-ref-card tk-hd rc-tugas" aria-label="Tugas tiket">
    <div class="tk-hd-main">
      <div class="tk-detail-title-line"><span class="senlert-category-thumb" aria-hidden="true">@include('partials.category-thumbnail', ['fungsi' => $tiket->fungsi, 'gambar' => $tiket->gambarKartu(), 'platform' => $tiket->platform_sumber])</span><h2 class="tk-detail-title">{{ $tiket->ringkasan }}</h2></div>
      <div class="tk-detail-chips"><span class="tk-detail-chip" style="background:{{ $tingkatBg }};color:{{ $tingkatFg }}">Tingkat: {{ $tingkat !== '' ? ucfirst($tingkat) : 'Belum ditetapkan' }}</span>@if ($tiket->alertKini())<span class="tk-detail-chip tk-u-chip-abu">{{ $tiket->alertKini() }}</span>@endif<span class="tk-detail-chip {{ $tiket->status->kelas() }}">{{ $tiket->status->label() }}</span>@if ($tiket->fungsi)<span class="tk-detail-chip tk-u-chip-abu">{{ \App\Enums\FungsiPolres::tryFrom($tiket->fungsi)?->labelUntuk($tiket->satuanTujuan->jenis) ?? $tiket->fungsi }}</span>@endif</div>
      <p class="tk-hd-meta">Dibuat {{ \App\Support\Zona::waktu($tiket->created_at) }} · {{ $tiket->satuanTujuan->nama }} · {{ $slaLabel }}</p>
    </div>
    <ol class="tk-detail-steps" aria-label="Tahapan tiket">
      @foreach ($langkah as $index => $langkahTiket)
        <li class="{{ $kelasTahap($langkahTiket) }}" @if ($langkahTiket['sekarang']) aria-current="step" @endif><span class="bar" aria-hidden="true"></span><span class="code">Tahap {{ $index + 1 }}</span><span class="label">{{ $langkahTiket['label'] }}</span><span class="tk-ref-meta">{{ $langkahTiket['waktu'] ? \App\Support\Zona::waktu($langkahTiket['waktu'], 'd M, H.i') : ($langkahTiket['sekarang'] ? 'Sekarang' : '—') }}</span></li>
      @endforeach
    </ol>
  </section>

  <div class="tk-detail-columns">
    <div class="tk-detail-primary">
      <section class="tk-ref-card rc-giliran" aria-label="Giliran dan langkah Anda">
        <dl class="rc-status">
      <div><dt>Tahap sekarang</dt><dd>{{ $tahapKini }}</dd>@if ($tahapKini !== $tiket->status->label())<span>{{ $tiket->status->label() }}</span>@endif</div>
      <div><dt>Giliran</dt><dd>{{ $aksiUtama->isNotEmpty() ? 'Anda' : $giliran[0] }}</dd><span>{{ $giliran[1] }}</span></div>
        </dl>
    <div class="rc-langkah">
      @foreach ($terhalang as $labelAksi => $pesan)
        <p class="tk-ref-callout rc-terhalang" role="note"><b>Belum bisa {{ mb_strtolower($labelAksi) }}.</b> {{ $pesan }}@if ($penerimaBelum->isNotEmpty() && $bolehDisposisi) <a href="#tk-disposisi">Buat link baru untuk penerima</a>@endif</p>
      @endforeach
      @if ($terhalang->isEmpty() && $penerimaBelum->isNotEmpty() && $bolehDisposisi)
        <p class="tk-ref-callout rc-terhalang" role="note">{{ trim($menungguPenerima) }} <a href="#tk-disposisi">Buat link baru bila link hilang</a></p>
      @endif
      @if ($tiket->minta_alih_pada)
        <div class="tk-ref-callout rc-salah-wilayah" role="note" id="tk-minta-alih">
          <p><b>{{ $tiket->satuanTujuan->nama }} menyatakan tiket ini bukan wilayahnya</b>@if ($tiket->mintaAlihUsul) dan mengusulkan <b>{{ $tiket->mintaAlihUsul->nama }}</b>@endif. Alasan: {{ $tiket->minta_alih_alasan }}</p>
          @if ($satuanAlih->isNotEmpty())
            <div class="tk-u-row8-mt8">
              @if ($tiket->mintaAlihUsul && $satuanAlih->contains('id', $tiket->minta_alih_usul_id))
                <form method="post" action="/tiket/{{ $tiket->id }}/alihkan" onsubmit="return confirm('Alihkan tiket ke {{ $tiket->mintaAlihUsul->nama }}?')">@csrf<input type="hidden" name="satuan_tujuan_id" value="{{ $tiket->minta_alih_usul_id }}"><input type="hidden" name="alasan" value="Salah wilayah, dikembalikan {{ $tiket->satuanTujuan->nama }}: {{ $tiket->minta_alih_alasan }}"><button type="submit" class="fd-btn fd-btn-primary">Alihkan ke {{ $tiket->mintaAlihUsul->nama }}</button></form>
              @endif
              <a class="fd-btn fd-btn-outline" href="#tkAlihSatuan" onclick="document.querySelector('#tkAlihSatuan').closest('details').open=true">Pilih Polda lain</a>
            </div>
            <details class="tk-aksi" @if ($errors->hasAny(['catatan_tolak', 'tolak_alih'])) open @endif><summary>Tetap di {{ $tiket->satuanTujuan->nama }}</summary>
              <form method="post" action="/tiket/{{ $tiket->id }}/minta-alih/tolak">@csrf
                <label for="tkTolakAlih">Alasan tiket tetap di Polda ini (wajib)</label>
                @if ($pesanTolak = $galat('catatan_tolak', 'tolak_alih'))<span class="tk-galat-bidang" role="alert">{{ $pesanTolak }}</span>@endif
                <textarea id="tkTolakAlih" name="catatan_tolak" rows="2" maxlength="1000" required>{{ old('catatan_tolak') }}</textarea>
                <button type="submit" class="secondary">Tetapkan tetap di Polda ini</button>
              </form>
            </details>
          @else
            <p class="tk-ref-meta">Menunggu Mabes mengalihkan tiket ke Polda yang benar.</p>
          @endif
        </div>
      @endif
      @foreach ($polresSalahWilayah as $sw)
        <div class="tk-ref-callout rc-salah-wilayah" role="note">
          <p><b>{{ $sw['disposisi']->penerima() }} menyatakan bukan wilayahnya.</b> Alasan: {{ $sw['hasil']->alasan }}</p>
          @if ($bolehDisposisi)
            <form method="post" action="/tiket/{{ $tiket->id }}/disposisi/{{ $sw['disposisi']->id }}/pindah" class="tk-u-row8-mt8" onsubmit="return confirm('Cabut link {{ $sw['disposisi']->penerima() }} dan buat link untuk Polres yang dipilih?')">@csrf
              <label class="fd-sr" for="tkPindah-{{ $sw['disposisi']->id }}">Polres yang benar</label>
              <select id="tkPindah-{{ $sw['disposisi']->id }}" name="satuan_id" data-cari="Cari Polres" required><option value="">Pilih Polres yang benar</option>@foreach ($penerimaPilihan->whereNotIn('id', [$sw['disposisi']->satuan_id, $tiket->satuan_tujuan_id]) as $p)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endforeach</select>
              <button type="submit" class="fd-btn fd-btn-primary">Pindahkan link</button>
            </form>
            @if ($bolehMintaAlih)<p class="tk-ref-meta">Ternyata wilayah Polda lain? <a href="#tkMintaAlih" onclick="document.querySelector('#tkMintaAlih').closest('details').open=true">Kembalikan ke Mabes</a>.</p>@endif
          @endif
        </div>
      @endforeach
      @if ($petunjukTeruskan ?? $petunjukPolda)<p class="tk-ref-callout rc-terhalang" role="note"><b>Langkah berikutnya.</b> {{ $petunjukTeruskan ?? $petunjukPolda }}</p>@endif
      @if ($aksiUtama->isNotEmpty())
        <h3 class="rc-langkah-judul">Langkah Anda</h3>
        <div class="tk-ref-actions rc-aksi-utama">
          @foreach ($aksiUtama as $item)
            @include('tiket._form-status', ['item' => $item, 'idJangkar' => $loop->first ? 'tk-utama' : ''])
          @endforeach
        </div>
      @elseif ($bolehBukti || $bolehHasilCek)
        <h3 class="rc-langkah-judul">Langkah Anda</h3>
        <div class="rc-aksi-baris">
          @if ($bolehHasilCek)<a class="fd-btn fd-btn-primary" href="#tk-hasil-title">Catat hasil cek</a>@endif
          @if ($bolehBukti)<a class="fd-btn {{ $bolehHasilCek ? 'fd-btn-outline' : 'fd-btn-primary' }}" href="#tk-unggah">Unggah bukti penanganan</a>@endif
        </div>
      @else
        <p class="tk-ref-sub">Pada tahap ini tidak ada yang perlu Anda lakukan.</p>
      @endif
      @if ($flyer)
        @include('hoaks._flyer-kartu', $flyer + ['tiket' => $tiket, 'id' => 'tk-flyer', 'kelas' => 'hk-ringkas-kotak', 'keHoaks' => true])
        @include('hoaks._flyer-dialog', $flyer + ['tiket' => $tiket, 'kembali' => 'tiket'])
      @endif
      <div class="rc-aksi-baris">
        @if ($bolehBukti)<a class="fd-btn fd-btn-outline" href="#tk-draf-title">Draf klarifikasi autonomus</a>@endif
        <a class="fd-btn fd-btn-outline tk-unduh-pdf" href="{{ route('tiket.laporan.pdf', $tiket->id) }}">Unduh PDF</a>
      </div>
    </div>
      </section>

      <div class="tk-tabs" role="tablist" aria-label="Bagian tiket" data-tk-tabs data-tab-awal="{{ $tabAwal }}" hidden>
        <button type="button" role="tab" id="tk-tab-kasus" aria-controls="tk-panel-kasus" aria-selected="false" data-tab="kasus">Kasus</button>
        @if ($adaDisposisi)<button type="button" role="tab" id="tk-tab-disposisi" aria-controls="tk-panel-disposisi" aria-selected="false" data-tab="disposisi">Disposisi</button>@endif
        <button type="button" role="tab" id="tk-tab-bukti" aria-controls="tk-panel-bukti" aria-selected="false" data-tab="bukti">{{ $bolehBukti ? 'Unggah bukti' : 'Bukti' }}</button>
        <button type="button" role="tab" id="tk-tab-riwayat" aria-controls="tk-panel-riwayat" aria-selected="false" data-tab="riwayat">Riwayat</button>
      </div>

      <div class="tk-panel" role="tabpanel" id="tk-panel-kasus" aria-labelledby="tk-tab-kasus" data-panel="kasus">
      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-summary-title">
        <div><h3 id="tk-summary-title" class="tk-ref-heading">{{ $tiket->isu ? 'Ringkasan sentimen' : 'Ringkasan aduan' }}</h3><p class="tk-ref-copy tk-u-mt8m">{{ $tiket->isu?->judul() ?: $tiket->ringkasan }}</p>@if ($tiket->isu?->keteranganJudul())<p class="tk-ref-copy">{{ $tiket->isu->keteranganJudul() }}</p>@endif</div>
        <dl class="tk-ref-facts"><div><dt>Nomor tiket</dt><dd class="tk-u-mono tk-nomor">{{ $tiket->nomor }}</dd></div><div><dt>Sumber</dt><dd>{{ $platform ?: 'Belum ada sumber konten' }}</dd></div><div><dt>Satuan tujuan</dt><dd>{{ $tiket->satuanTujuan->nama }}</dd></div><div><dt>Fungsi</dt><dd>{{ $tiket->fungsi ? (\App\Enums\FungsiPolres::tryFrom($tiket->fungsi)?->labelUntuk($tiket->satuanTujuan->jenis) ?? $tiket->fungsi) : 'Belum ditetapkan' }}</dd></div><div><dt>Batas respons</dt><dd>{{ $tiket->sla_batas_at ? \App\Support\Zona::waktu($tiket->sla_batas_at, 'd M Y, H.i') : ($tiket->labelJeda() ?? 'Belum ditetapkan') }}</dd></div>@if ($tiket->poin_respons !== null)<div><dt>Poin respons</dt><dd><b>{{ $tiket->poin_respons > 0 ? '+' : '' }}{{ $tiket->poin_respons }}</b></dd></div>@endif</dl>
      </section>

      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-source-title">
        <h3 id="tk-source-title" class="tk-ref-heading">Postingan sumber</h3>
        @include('partials.keterangan-metrik')
        @if ($tiket->capture_path)<img src="/tiket/{{ $tiket->id }}/capture" alt="Tangkapan layar postingan sumber" loading="lazy" onerror="this.style.display='none'" class="tk-u-media tk-u-media-img">@endif
        @php $daftarSumber = ($tiket->isu?->sumber ?? collect())->sortByDesc('engagement')->values(); @endphp
        @if ($daftarSumber->count() > 1)<p class="tk-ref-sub tk-u-m0">{{ $daftarSumber->count() }} postingan, urut dari interaksi tertinggi. Total interaksi {{ number_format($daftarSumber->sum('engagement'), 0, ',', '.') }}.</p>@endif
        @forelse ($daftarSumber->take(3) as $sumber)
          @include('tiket.postingan-sumber')
        @empty<div class="tk-ref-callout">Belum ada postingan sumber untuk tiket ini.</div>@endforelse
        @if ($daftarSumber->count() > 3)
          <details><summary class="tk-u-sum">Tampilkan {{ $daftarSumber->count() - 3 }} postingan lain</summary>
            <div class="tk-u-col12">@foreach ($daftarSumber->slice(3) as $sumber)@include('tiket.postingan-sumber')@endforeach</div>
          </details>
        @endif
      </section>

      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-hasilcek-title">
        <h3 id="tk-hasilcek-title" class="tk-ref-heading">Hasil cek</h3>
        @if (! $laporan)<p class="tk-ref-sub">Belum ada hasil cek yang dicatat untuk tiket ini.</p>@else<div class="tk-ref-callout">Hasil cek terakhir: <b>{{ \App\Models\HasilCek::LABEL[$laporan->hasil] ?? $laporan->hasil }}</b>@if ($laporan->alasan)<br>{{ $laporan->alasan }}@endif</div>@endif
      </section>
      @include('tiket._hasil-cek-kartu')

      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-sentiment-title">
        <h3 id="tk-sentiment-title" class="tk-ref-heading">Sentimen sebelum dan sesudah tiket dibuat</h3>
        <p class="tk-ref-meta">Porsi konten negatif, netral, dan positif pada data ini.</p>
        @if ($sentimen)
          @foreach (['sebelum' => 'Sebelum', 'sesudah' => 'Sesudah'] as $kunci => $label)
            <div class="tk-ref-barrow"><span>{{ $label }}</span><div class="bar" role="img" aria-label="{{ $label }}: negatif {{ $sentimen[$kunci]['negatif'] }}%, netral {{ $sentimen[$kunci]['netral'] }}%, positif {{ $sentimen[$kunci]['positif'] }}%"><i class="tk-u-neg" style="width:{{ $sentimen[$kunci]['negatif'] }}%"></i><i class="tk-u-net" style="width:{{ $sentimen[$kunci]['netral'] }}%"></i><i class="tk-u-pos" style="width:{{ $sentimen[$kunci]['positif'] }}%"></i></div><b>{{ $sentimen[$kunci]['jumlah'] }}</b></div>
          @endforeach
          <div class="tk-ref-meta">Jumlah konten yang sudah dinilai pada masing-masing periode.</div>
        @else
<div class="tk-ref-callout">Belum ada data sentimen sebelum dan sesudah tiket dibuat.</div>
@endif
        @include('partials.keterangan-sentimen', ['sentimenDiperbarui' => $tiket->isu?->dihitung_pada])
      </section>
      </div>

      @if ($adaDisposisi)
      <div class="tk-panel" role="tabpanel" id="tk-panel-disposisi" aria-labelledby="tk-tab-disposisi" data-panel="disposisi">
      <section class="tk-ref-card tk-ref-section" id="tk-disposisi" aria-labelledby="tk-disposisi-title">
        <h3 id="tk-disposisi-title" class="tk-ref-heading">Disposisi dan link penanganan</h3>
        <p class="tk-ref-copy">Pilih penerima dan perintah, lalu kirim tiap link lewat WhatsApp. Penerima mengisi tanpa perlu akun. Semua bukti dan status tampil di sini.</p>

        @if (session('link_baru'))
          <div class="tk-ref-item tk-u-item-info"><div class="tk-ref-form">@include('link._baru')</div></div>
        @endif
        @foreach (session('link_baru_daftar', []) as $i => $baru)
          <div class="tk-ref-item tk-u-item-info"><p class="tk-ref-heading" style="margin:0 0 6px">Untuk {{ $baru['penerima'] }}</p><div class="tk-ref-form">@include('link._baru', ['baru' => $baru, 'idPesan' => 'tk-pesan-lembar-'.$i])</div></div>
        @endforeach

        @forelse ($tiket->disposisi->whereNull('dicabut_pada') as $d)
          <article class="tk-ref-item">
            <div class="tk-u-between8"><b>{{ $d->induk_id ? '↳ ' : '' }}{{ $d->penerima() }}</b><span class="tk-detail-chip tk-u-chip-abu">{{ $d->statusPantau() }}</span></div>
            <p class="tk-ref-meta">{{ $d->dibuka_pada ? 'Dibuka '.($d->nama_petugas ? 'oleh '.$d->nama_petugas.' ('.$d->nrp.') ' : '').\App\Support\Zona::waktu($d->dibuka_pada, 'd M, H.i') : 'Belum dibuka' }} · {{ $d->bukti->count() }} bukti · berlaku sampai {{ \App\Support\Zona::waktu($d->kedaluwarsa_pada, 'd M, H.i') }}</p>
            @if ($d->perintah->isNotEmpty())
              <p class="tk-ref-meta"><b>Perintah selesai {{ $d->perintah->whereNotNull('selesai_pada')->count() }} dari {{ $d->perintah->count() }}</b></p>
              <ul class="tk-perintah-papan">@foreach ($d->perintah as $p)<li class="{{ $p->selesai_pada ? 'selesai' : '' }}">{{ $p->selesai_pada ? '✓' : '○' }} {{ $p->teks }}@if ($p->selesai_pada) <small>({{ \App\Support\Zona::waktu($p->selesai_pada, 'd M, H.i') }})</small>@endif</li>@endforeach</ul>
            @endif
            @if ($bolehDisposisi)
              <div class="tk-u-row8-mt8">
                {{-- Link masih berlaku: buka lagi pesannya. Link lama (sebelum token disimpan) atau kedaluwarsa: buat ulang. --}}
                @if ($urlLink = $d->url())
                  <details class="tk-buka-link"><summary class="tk-ref-button">Buka link</summary>
                    <div class="tk-ref-form">@include('link._baru', ['baru' => ['penerima' => $d->penerima(), 'wa' => $d->nomorWa(), 'url' => $urlLink, 'instruksi' => $d->instruksi, 'kedaluwarsa' => $d->kedaluwarsa_pada?->toIso8601String()], 'idPesan' => 'tk-pesan-link-'.$d->id])</div>
                  </details>
                @else
                  <form method="post" action="/tiket/{{ $tiket->id }}/disposisi/{{ $d->id }}/ulang">@csrf<button type="submit" class="tk-ref-button">{{ $d->aktif() ? 'Buat link baru' : 'Aktifkan link lagi' }}</button></form>
                @endif
                @unless ($d->dicabut_pada)<form method="post" action="/tiket/{{ $tiket->id }}/disposisi/{{ $d->id }}/cabut" onsubmit="return confirm('Cabut link penanganan ini? Penerima tidak bisa membukanya lagi.')">@csrf<button type="submit" class="tk-ref-button" style="background:#fff;color:#B91C1C;border:1px solid #FECACA">Cabut</button></form>@endunless
              </div>
              @if (! $d->induk_id && ! $d->dicabut_pada)
                <details class="tk-aksi"><summary>Salah penerima? Ganti</summary>
                <form method="post" action="/tiket/{{ $tiket->id }}/disposisi/{{ $d->id }}/ganti" onsubmit="return confirm('Ganti penerima? Link lama langsung dicabut dan link baru dibuat.')">@csrf
                  <label for="tk-ganti-{{ $d->id }}">Penerima yang benar</label>
                  <select id="tk-ganti-{{ $d->id }}" name="satuan_id" data-cari="Cari satuan" required><option value="" disabled selected>Pilih satuan</option>@foreach ($penerimaPilihan->where('id', '!=', $d->satuan_id) as $satuan)<option value="{{ $satuan->id }}">{{ $satuan->nama }}</option>@endforeach</select>
                  <label for="tk-ganti-alasan-{{ $d->id }}">Alasan penggantian (wajib)</label>
                  <textarea id="tk-ganti-alasan-{{ $d->id }}" name="alasan" rows="2" maxlength="1000" required></textarea>
                  <button type="submit" class="secondary">Ganti penerima</button>
                </form></details>
              @endif
            @endif
          </article>
        @empty<div class="tk-ref-callout">Belum ada penerima.</div>@endforelse

        @if ($bolehDisposisi && $lembar)
          @php $pesanDisposisi = $galat('satuan_id', 'bagian', 'instruksi', 'disposisi'); @endphp
          @if ($lembar['hoaks'])<p class="tk-ref-callout rc-terhalang" role="note"><b>Hasil cek: hoaks.</b> Kirim perintah klarifikasi ke Humas lewat link WhatsApp.</p>@endif
          <form method="post" action="/tiket/{{ $tiket->id }}/disposisi/lembar" class="tk-ref-form tk-lembar">
            @csrf
            <h4 class="tk-lembar-judul">Lembar disposisi</h4>
            <p class="tk-ref-meta">{{ $lembar['sumber'] === 'autonomus' ? 'Penerima dan perintah disiapkan autonomus dari isi tiket. Periksa sebelum mengirim.' : 'Panduan umum menurut jenis kasus. Periksa sebelum mengirim.' }}</p>
            @if ($pesanDisposisi)<span class="tk-galat-bidang" role="alert">{{ $pesanDisposisi }}</span>@endif
            <fieldset>
              <legend>1. Kepada</legend>
              <p class="tk-ref-meta">Penerima saran boleh diganti atau dihapus.</p>
              @php
                $saranNilai = collect($lembar['disarankan'])->pluck('nilai')->all();
                // Kunci asli dipertahankan agar penerima_khusus[] lama tetap sejajar.
                $terisi = old('penerima') !== null ? array_filter((array) old('penerima'), fn ($v) => $v !== null && $v !== '') : [...$saranNilai, ''];
                // Saran yang tak ada di daftar pilihan (mis. Polda tujuan tanpa satker) tetap bisa dipilih.
                $lembar['pilihan'] = array_merge($lembar['pilihan'], collect($lembar['disarankan'])->reject(fn ($o) => collect($lembar['pilihan'])->contains('nilai', $o['nilai']))->all());
              @endphp
              <div class="tk-penerima-daftar" data-penerima-daftar>
                @foreach ($terisi ?: [''] as $i => $nilai)
                  @include('tiket._baris-penerima', ['nilai' => $nilai, 'saran' => $nilai !== '' && in_array($nilai, $saranNilai, true), 'urut' => $loop->iteration, 'khusus' => (string) (old('penerima_khusus')[$i] ?? '')])
                @endforeach
              </div>
              <template data-penerima-templat>@include('tiket._baris-penerima', ['nilai' => '', 'saran' => false, 'urut' => 0, 'khusus' => ''])</template>
              <button type="button" class="secondary tk-penerima-tambah" data-penerima-tambah hidden>+ Tambah penerima</button>
            </fieldset>
            <fieldset>
              <legend>2. Perintah</legend>
              @foreach ($lembar['perintah'] as $teks)
                <label class="tk-centang"><input type="checkbox" name="perintah[]" value="{{ $teks }}" @checked(old('perintah') !== null ? in_array($teks, (array) old('perintah')) : true)><span>{{ $teks }}</span></label>
              @endforeach
              @foreach (array_diff(array_values(array_filter((array) old('perintah'), 'is_string')), $lembar['perintah']) as $teks)
                <label class="tk-centang tk-centang-sendiri"><input type="checkbox" name="perintah[]" value="{{ $teks }}" checked><span>{{ $teks }}</span><button type="button" class="tk-langkah-hapus" data-langkah-hapus aria-label="Hapus langkah {{ $teks }}"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 4l8 8M12 4l-8 8"/></svg></button></label>
              @endforeach
              <div class="tk-langkah-tambah">
                <label for="tk-perintah-lain">Tambah langkah sendiri</label>
                <div class="tk-langkah-baris">
                  <input id="tk-perintah-lain" type="text" name="perintah_lain" maxlength="200" value="{{ old('perintah_lain') }}" placeholder="Tulis langkah, lalu tekan Tambah">
                  <button type="button" class="secondary" data-langkah-tambah>+ Tambah</button>
                </div>
                <p class="tk-ref-meta" data-langkah-catatan aria-live="polite"></p>
              </div>
            </fieldset>
            <fieldset>
              <legend>3. Batas lapor</legend>
              <p class="tk-lembar-batas">Mengikuti batas waktu tiket: <b>{{ $tiket->sla_batas_at ? \App\Support\Zona::waktu($tiket->sla_batas_at, 'd M Y, H.i') : ($tiket->labelJeda() ?? 'belum ditetapkan') }}</b></p>
            </fieldset>
            <button type="submit" class="tk-lembar-kirim">Kirim disposisi</button>
          </form>
        @endif
      </section>
      </div>
      @endif

      <div class="tk-panel" role="tabpanel" id="tk-panel-bukti" aria-labelledby="tk-tab-bukti" data-panel="bukti">
      @include('tiket._bukti')

      @if ($bolehBukti)
      <section class="tk-ref-card tk-ref-section" id="tk-draf" aria-labelledby="tk-draf-title">
        <div class="tk-draf-baris">
          <div><h3 id="tk-draf-title" class="tk-ref-heading">Draf klarifikasi resmi</h3><p class="tk-ref-meta">Autonomus menyusun draf dari isi tiket dan hasil cek. Contoh balasan: pengaduan diterima, sudah ditindak di lapangan, ternyata hoaks.</p></div>
          <form method="post" action="/tiket/{{ $tiket->id }}/draf-klarifikasi">@csrf<button type="submit" class="fd-btn fd-btn-outline">Buat draf dengan Autonomus</button></form>
        </div>
        @if (session('draf_info'))<p class="tk-ref-callout" role="status">{{ session('draf_info') }}</p>@endif

        @if (session('draf'))
          <div class="tk-ref-form"><label for="tk-draf-isi">Draf autonomus. Periksa semua fakta sebelum publikasi. Sistem tidak menerbitkan draf ini.</label><textarea id="tk-draf-isi" rows="10">{{ session('draf') }}</textarea></div>
        @endif
      </section>
      @endif

      @if ($tiket->waPesan->isNotEmpty())
      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-wa-title">
        <h3 id="tk-wa-title" class="tk-ref-heading">Laporan WhatsApp</h3>
        <p class="tk-ref-sub tk-u-mb10">Pesan dari nomor WA satuan yang terdaftar. Belum dihitung sebagai bukti penutupan.</p>
        @foreach ($tiket->waPesan as $wa)
          <article class="tk-ref-item"><p class="tk-ref-meta">{{ \App\Support\Zona::waktu($wa->diterima_pada, 'd M, H.i') }} · {{ $wa->nomor->satuan->nama }}</p><p class="tk-u-wa-isi">{{ $wa->isi }}</p></article>
        @endforeach
      </section>
      @endif
      </div>

      <div class="tk-panel" role="tabpanel" id="tk-panel-riwayat" aria-labelledby="tk-tab-riwayat" data-panel="riwayat">
      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-timeline-title">
        <h3 id="tk-timeline-title" class="tk-ref-heading">Riwayat penanganan</h3>
        <p class="tk-ref-meta">Semua langkah pada tiket ini, urut waktu.</p>
        <div class="tk-ref-timeline">
          <div class="tk-ref-event"><time class="tk-ref-event-time">{{ $tiket->created_at?->timezone(\App\Support\Zona::nama())->translatedFormat('H.i') }}</time><span class="tk-ref-event-rail"><i class="tk-ref-event-dot"></i></span><div class="tk-ref-event-body"><b>Tiket dibuat</b><p>{{ $tiket->created_at?->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y') }} · <span class="tk-nomor">{{ $tiket->nomor }}</span></p></div></div>
          @forelse ($tiket->statusLog as $log)
            <div class="tk-ref-event"><time class="tk-ref-event-time">{{ $log->waktu->timezone(\App\Support\Zona::nama())->translatedFormat('H.i') }}</time><span class="tk-ref-event-rail"><i class="tk-ref-event-dot" style="background:{{ $log->ke->value === 'tertangani' ? '#22C55E' : '#1E5EFF' }}"></i></span><div class="tk-ref-event-body"><b>{{ $log->ke->label() }}</b><p>{{ $log->waktu?->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y') }}@if ($log->catatan) · {{ $log->catatan }}@endif</p></div></div>
          @empty
          @endforelse
          @foreach ($tiket->perintah as $perintah)
            <div class="tk-ref-event"><time class="tk-ref-event-time">{{ $perintah->created_at->timezone(\App\Support\Zona::nama())->translatedFormat('H.i') }}</time><span class="tk-ref-event-rail"><i class="tk-ref-event-dot tk-u-dot-amber"></i></span><div class="tk-ref-event-body"><b>Perintah ke {{ \App\Enums\FungsiPolres::tryFrom($perintah->fungsi)?->labelUntuk($tiket->satuanTujuan->jenis) ?? $perintah->fungsi }}</b><p>{{ $perintah->created_at?->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y') }} · {{ $perintah->selesai_pada ? 'Selesai' : 'Menunggu' }}</p></div></div>
          @endforeach
        </div>
      </section>
      </div>

    </div>

    <aside class="tk-detail-aside">
      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-recipient-title"><h3 id="tk-recipient-title" class="tk-ref-heading">Penerima tiket</h3><p class="tk-ref-meta">Satuan yang ditugasi menangani tiket ini.</p><dl class="tk-ref-facts tk-u-facts-1"><div><dt>Satuan</dt><dd>{{ $tiket->satuanTujuan->nama }}</dd></div></dl>
@if ($tiket->minta_alih_pada)<p class="tk-ref-meta">Dikembalikan ke Mabes {{ \App\Support\Zona::waktu($tiket->minta_alih_pada, 'd M, H.i') }}, menunggu keputusan Mabes.</p>@endif
        @if ($satuanAlih->isNotEmpty())
            <details class="tk-aksi" @if ($galatAlih) open @endif><summary>Ubah satuan penerima</summary>
            <form method="post" action="/tiket/{{ $tiket->id }}/alihkan" onsubmit="return confirm('Ubah satuan penerima tiket ini?')">@csrf
              <p class="tk-ref-meta">Link penanganan lama dicabut, dan batas respons dimulai ulang untuk satuan baru.</p>
              <label for="tkAlihSatuan">Satuan penerima yang benar</label>
              @if ($pesanAlih = $galat('satuan_tujuan_id', 'alihkan'))<span id="tkAlihSatuan-galat" class="tk-galat-bidang" role="alert">{{ $pesanAlih }}</span>@endif
              <select id="tkAlihSatuan" name="satuan_tujuan_id" data-cari="Cari satuan" required aria-invalid="{{ $pesanAlih ? 'true' : 'false' }}" @if ($pesanAlih) aria-describedby="tkAlihSatuan-galat" @endif><option value="">Pilih satuan</option>@foreach ($satuanAlih as $s)<option value="{{ $s->id }}" @selected(old('satuan_tujuan_id') == $s->id)>{{ $s->nama }}</option>@endforeach</select>
              <label for="tkAlihAlasan">Alasan pengalihan (wajib)</label>
              @error('alasan')<span id="tkAlihAlasan-galat" class="tk-galat-bidang" role="alert">{{ $message }}</span>@enderror
              <textarea id="tkAlihAlasan" name="alasan" rows="2" maxlength="1000" required aria-invalid="{{ $errors->has('alasan') ? 'true' : 'false' }}" @error('alasan') aria-describedby="tkAlihAlasan-galat" @enderror>{{ $galatAlih ? old('alasan') : '' }}</textarea>
              <button type="submit" class="secondary">Simpan penerima</button>
            </form></details>
          @endif
        @if ($bolehKembalikanKePolda)
            <details class="tk-aksi" @if ($galatKembalikan) open @endif><summary>Bukan wilayah kami? Tolak dan kembalikan ke Polda</summary>
            <form method="post" action="/tiket/{{ $tiket->id }}/kembalikan-polda" onsubmit="return confirm('Tolak tiket ini dan kembalikan ke Polda?')">@csrf
              @if ($pesanKembali = $galat('alasan_kembali', 'kembalikan_polda'))<span class="tk-galat-bidang" role="alert">{{ $pesanKembali }}</span>@endif
              <label for="tkKembalikanPolda">Alasan penolakan (wajib)</label>
              <textarea id="tkKembalikanPolda" name="alasan_kembali" rows="2" maxlength="1000" required>{{ old('alasan_kembali') }}</textarea>
              <button type="submit" class="secondary">Tolak dan kembalikan ke Polda</button>
            </form></details>
          @endif
        @if ($bolehMintaAlih)
            <details class="tk-aksi" @if ($galatMintaAlih) open @endif><summary>Bukan wilayah kami? Kembalikan ke Mabes</summary>
            <form method="post" action="/tiket/{{ $tiket->id }}/minta-alih" onsubmit="return confirm('Kembalikan tiket ke Mabes karena bukan wilayah Polda ini?')">@csrf
              @if ($pesanMinta = $galat('alasan_alih', 'usul_satuan_id', 'minta_alih'))<span class="tk-galat-bidang" role="alert">{{ $pesanMinta }}</span>@endif
              <label for="tkMintaAlih">Lokasi sebenarnya di Polda (boleh kosong)</label>
              <select id="tkMintaAlih" name="usul_satuan_id" data-cari="Cari Polda"><option value="">Tidak tahu</option>@foreach ($poldaUsul as $p)<option value="{{ $p->id }}" @selected(old('usul_satuan_id') == $p->id)>{{ $p->nama }}</option>@endforeach</select>
              <label for="tkMintaAlihAlasan">Alasan (wajib)</label>
              <textarea id="tkMintaAlihAlasan" name="alasan_alih" rows="2" maxlength="1000" required>{{ old('alasan_alih') }}</textarea>
              <button type="submit" class="secondary">Kembalikan ke Mabes</button>
            </form></details>
          @endif
      </section>

      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-validation-title">
        <h3 id="tk-validation-title" class="tk-ref-heading">Validasi penutupan</h3>
        <p class="tk-ref-meta">Syarat menutup tiket dan status validasinya.</p>
        @if ($belumTertangani)
        <ul class="tk-ref-checks">
          @foreach ([
            ['Bukti respons awal', $adaRespons],
            ['Bukti penyelesaian: berkas dan jenis tindakan', $buktiLengkap],
            ['Hasil cek resmi Benar, Hoaks, atau Di luar kewenangan'.($laporan ? ': '.(\App\Models\HasilCek::LABEL[$laporan->hasil] ?? $laporan->hasil) : ''), $hasilFinal],
            ...($penerimaLinkBelum === null ? [] : [['Penerima link selesai'.($penerimaLinkBelum->isNotEmpty() ? ' (menunggu '.$penerimaLinkBelum->map->penerima()->join(', ').')' : ''), $penerimaLinkBelum->isEmpty()]]),
            ['Masuk Menunggu validasi', $tiket->status === \App\Enums\StatusTiket::MenungguValidasi],
          ] as [$syarat, $ok])
          <li class="{{ $ok ? 'ok' : '' }}"><span class="mark">{{ $ok ? '✓' : '○' }}</span><span>{{ $syarat }}@if (! $ok && $bolehHasilCek && str_starts_with($syarat, 'Hasil cek resmi')) · <a href="#tk-hasil-title">Isi sekarang</a>@endif</span></li>
          @endforeach
        </ul>
        <p class="tk-ref-meta">Divalidasi {{ $validatorMabes ? 'Mabes' : $tiket->satuanTujuan->nama.' atau Mabes' }}.</p>
        @if ($aksi->contains('kode', 'tertangani'))
          <a class="fd-btn fd-btn-primary" href="#tk-utama">Periksa dan validasi</a>
        @elseif ($tiket->status !== \App\Enums\StatusTiket::MenungguValidasi)
          <p class="tk-ref-meta">Tombol Setujui dan tutup tiket muncul di Langkah Anda setelah semua syarat di atas terpenuhi.</p>
        @endif
        @unless (auth()->user()?->punyaPeran(\App\Enums\PeranKode::SuperAdmin))
          <div class="tk-ref-callout">Orang yang menutup tiket harus berbeda dari orang yang mengerjakan dan yang mencatat hasil cek.</div>
        @endunless
        @else
        <p class="tk-ref-meta">{{ $tiket->ditutup_pada ? 'Ditutup '.\App\Support\Zona::waktu($tiket->ditutup_pada, 'd M, H.i').($penutup ? ' oleh '.$penutup : '') : 'Tiket sudah ditutup' }}.</p>
        @endif
      </section>

      <section class="tk-ref-metric" aria-labelledby="tk-sla-title"><h3 id="tk-sla-title">Waktu &amp; poin respons</h3>
@if ($belumTertangani)<div class="rc-sisa {{ $slaLewat && ! $responsPertama ? 'is-lewat' : '' }}"><span class="rc-sisa-label">{{ ! $responsPertama ? 'Sisa waktu respons' : 'Waktu respons' }}</span><b class="fd-n">{{ $sisaSla[0] }}</b><small>{{ $sisaSla[1] }}</small></div>@endif
<div><strong>{{ $durasiLabel }}</strong><small class="tk-u-sm-blk">{{ $belumTertangani ? 'sejak tiket ditugaskan' : 'dari ditugaskan sampai diajukan, tanpa masa menunggu validasi' }}</small></div>@if ($tiket->sla_batas_at)<div class="tk-u-sla-track"><div class="tk-u-sla-fill" style="width:{{ $slaLewat ? 100 : min(100, $durasiMenit / max(1, $durasiMenit + max(0, $slaMenit ?? 0)) * 100) }}%;background:{{ $slaLewat ? '#EA580C' : '#1E5EFF' }}"></div></div><small>{{ $slaLabel }}</small>@endif
@if ($tiket->poin_respons !== null)<small>Poin respons tercatat: <b>{{ $tiket->poin_respons > 0 ? '+' : '' }}{{ $tiket->poin_respons }}</b></small>@elseif ($poinEstimasi !== null)<small>Perkiraan poin bila ditutup sekarang: <b>{{ $poinEstimasi > 0 ? '+' : '' }}{{ $poinEstimasi }}</b> (masih bisa berubah)</small>@else<small>Poin respons{{ $belumTertangani ? ' (sementara)' : '' }}: <b>{{ $fmtPoin($poin['respons']) }}</b></small>@endif
<small>Poin penyelesaian{{ $belumTertangani ? ' (sementara)' : '' }}: <b>{{ $poin['penyelesaian'] === null && $belumTertangani ? 'masih berjalan' : $fmtPoin($poin['penyelesaian']) }}</b></small>
@if ($belumTertangani)<small>Poin masuk indeks kinerja setelah tiket divalidasi.</small>@endif</section>

      @if ($adaTindakanLain)
      <section class="tk-ref-card tk-ref-section tk-actions-card" aria-labelledby="tk-actions-title"><h3 id="tk-actions-title" class="tk-ref-heading">Tindakan lain</h3><p class="tk-ref-meta">Aksi tambahan di luar langkah utama tiket ini.</p><div class="tk-ref-actions">
        @if (! auth()->user()->hanyaLihat() && in_array(auth()->user()->perananAktif()->first()?->cakupan->jenis, ['mabes', 'polda'], true))
          @php
            $poldaTiket = \App\Models\Satuan::where('jenis', 'polda')->whereRaw('? like path || \'%\'', [$tiket->satuanTujuan->path])->first();
            $polresWa = $poldaTiket ? \App\Models\Satuan::denganTurunan($poldaTiket)->where('aktif', true)->whereIn('jenis', \App\Services\Tiket\TiketService::JENIS_POLRES)->orderBy('nama')->with('kontak')->get(['id', 'nama', 'telepon'])->each(function ($pr) { $pr->telepon_wa = filled($pr->telepon) && \App\Models\Satuan::keNomorWa($pr->telepon) ? $pr->telepon : $pr->kontak->pluck('telepon')->first(fn ($t) => \App\Models\Satuan::keNomorWa($t)); }) : collect();
          @endphp
          @if ($polresWa->isNotEmpty())
            <div class="tk-wa-polres"><label for="tkWaPolres">Bagikan ringkasan ke Polres (hanya informasi)</label>
              <select id="tkWaPolres" data-pesan="{{ \App\Support\PesanWa::ringkasan($tiket) }}">
                <option value="">Pilih Polres…</option>
                @foreach ($polresWa as $pr)
                  <option value="{{ \App\Models\Satuan::keNomorWa($pr->telepon_wa) }}" @disabled(! $pr->telepon_wa)>{{ $pr->nama }} · {{ $pr->telepon_wa ?: 'nomor WA belum diisi' }}</option>
                @endforeach
              </select>
              <button type="button" class="tk-ref-button tk-u-wa-bg tk-u-wa-a" onclick="var s=document.getElementById('tkWaPolres');if(!s.value){s.focus();return;}window.open('https://wa.me/'+s.value+'?text='+encodeURIComponent(s.dataset.pesan),'_blank','noopener')">Bagikan ringkasan lewat WhatsApp</button>
            </div>
          @endif
        @endif
        @foreach ($tombolWa as $tombol)
          <a class="tk-ref-button tk-u-wa-bg tk-u-wa-a" href="{{ \App\Support\PesanWa::tautan($tombol['nomor'] ?? (empty($tombol['tanpaNomor']) ? $nomorWaTujuan : null), $tombol['pesan']) }}" target="_blank" rel="noopener noreferrer">{{ $tombol['label'] }}</a>
        @endforeach
        @if (collect($tombolWa)->contains(fn ($t) => empty($t['tanpaNomor']) && empty($t['nomor'])) && ! $nomorWaTujuan)<span class="tk-ref-meta">Pilih sendiri kontak penerima di WhatsApp. Nomor WA satuan belum diisi di Master Data, atau Anda berada di satuan tujuan.</span>@endif
        @if ($aksiLain->isNotEmpty())
        <details class="tk-lain" @if ($aksiLain->contains('kode', $kodeGagal)) open @endif><summary>Aksi lain</summary>
          <div class="tk-lain-isi">
          @foreach ($aksiLain as $item)
            <details class="tk-aksi" @if ($kodeGagal === $item['kode']) open @endif><summary>{{ $item['label'] }}</summary>@include('tiket._form-status', ['item' => $item, 'idJangkar' => null])</details>
          @endforeach
          </div>
        </details>
        @endif
        @if ($belumTertangani && auth()->user()->punyaHak(\App\Enums\Hak::MenuEskalasi))<a href="/eskalasi" class="tk-u-eskalasi">Lihat di eskalasi</a>@endif
      </div></section>
      @endif

      @if ($bolehTautanPantau)
      <section class="tk-ref-card tk-ref-section" aria-labelledby="tk-pantau-title">
        <h3 id="tk-pantau-title" class="tk-ref-heading">Tautan pantau</h3>
        <p class="tk-ref-sub tk-u-mb10">Halaman ini hanya untuk dilihat, tanpa perlu masuk. Isinya kemajuan, riwayat, dan bukti tiket ini.</p>
        @if ($tiket->token_pantau)
          <input type="text" readonly value="{{ url('/pantau/'.$tiket->token_pantau) }}" id="tk-pantau-tautan" aria-label="Tautan pantau" onclick="this.select()" style="width:100%;min-height:42px;padding:10px 12px;border:1px solid #CBD5E1;border-radius:10px">
          <div class="tk-u-row8-mt10" style="flex-wrap:wrap">
            {{-- Tanpa izin papan klip (http atau peramban lama) teksnya dipilih supaya bisa disalin manual. --}}
            <button type="button" class="secondary" onclick="const i=document.getElementById('tk-pantau-tautan');i.select();(navigator.clipboard?navigator.clipboard.writeText(i.value):Promise.reject()).then(()=>this.textContent='Tersalin ✓',()=>this.textContent='Tautan dipilih, salin manual')">Salin tautan</button>
            <form method="post" action="/tiket/{{ $tiket->id }}/tautan-pantau">@csrf<button type="submit" class="secondary">Ganti tautan</button></form>
            <form method="post" action="/tiket/{{ $tiket->id }}/tautan-pantau/cabut" onsubmit="return confirm('Cabut tautan pantau? Siapa pun yang memegang tautan ini tidak bisa membukanya lagi.')">@csrf<button type="submit" class="secondary">Cabut tautan</button></form>
          </div>
        @else
          <form method="post" action="/tiket/{{ $tiket->id }}/tautan-pantau">@csrf<button type="submit" class="fd-btn fd-btn-primary">Buat tautan pantau</button></form>
        @endif
      </section>
      @endif


    </aside>
  </div>
</div>
@endsection