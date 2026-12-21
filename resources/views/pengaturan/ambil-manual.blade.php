@php
  $namaSumber = ['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'threads' => 'Threads', 'x' => 'X', 'youtube' => 'YouTube', 'media_online' => 'Media online'];
  $bisaKonfigurasi = auth()->user()->punyaHak(\App\Enums\Hak::AdminKonfigurasi);
  $layarBesar = false;
@endphp
@if ($scrapNow || $dataHistoris)
<section class="card panel pg-anchor" id="pg-ambil-manual" aria-labelledby="pg-ambil-manual-judul">
  <div class="panel-head"><div><h3 id="pg-ambil-manual-judul">Status sumber dan pengambilan manual</h3><p class="sub">Jumlah konten tersimpan per platform. Ambil data sekarang memakai kredit.</p></div></div>
  @if ($scrapNow)
  <form method="post" action="{{ route('pengaturan.scrap-now') }}" onsubmit="return confirm('Ambil data sekarang? Proses ini memakai kredit.')" class="pg-actions">@csrf
    @include('partials.scrap-catatan', ['kelas' => 'sub'])
    @if ($scrapNow['aktif'] && ! $scrapNow['menunggu'])<button type="submit" class="fd-btn fd-btn-primary">Ambil data sekarang</button>@endif
  </form>
  @endif
  <div class="adc-sumber-grid" id="status-sumber">
@foreach ($namaSumber as $kode => $nama)
@php
  $jumlah = (int) ($platform[$kode] ?? 0) + ($kode === 'facebook' ? (int) ($platform['facebook_group'] ?? 0) : 0);
  $st = $statusSumber[$kode];
  $berhasilPada = $st['terakhir_berhasil']?->timezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('j M H.i');
  $tanpaData = ! $jumlah && $st['status'] !== 'ok';
  $catatan = match ($st['status']) {
    'gagal' => 'Gagal '.$st['gagal_berturut'].' kali berturut-turut · '.($berhasilPada ? 'terakhir berhasil '.$berhasilPada : 'belum pernah berhasil'),
    'belum' => 'Belum pernah berhasil diambil',
    'nonaktif' => 'Sumber dinonaktifkan',
    'tidak_dikonfigurasi' => 'Belum diatur',
    default => $jumlah ? 'konten tersimpan' : 'Tidak ada konten tersimpan',
  };
  $bisaUlang = $scrapNow && $scrapNow['aktif'] && ! $scrapNow['menunggu'] && ($tanpaData || in_array($st['status'], ['gagal', 'belum'], true));
@endphp
<div class="adc-sumber{{ in_array($st['status'], ['gagal', 'belum'], true) ? ' is-peringatan' : '' }}"><span class="adc-sumber-nama"><img src="/assets/img/platforms/{{ $kode === 'media_online' ? 'newspaper' : $kode }}.svg" alt="" width="18" height="18">{{ $nama }}</span><span class="adc-sumber-angka fd-n">{{ $tanpaData ? 'Belum ada data' : number_format($jumlah, 0, ',', '.') }}</span><span class="adc-sumber-catatan">{{ $catatan }}</span>
@if ($bisaKonfigurasi && $st['galat'])<details><summary>Lihat pesan kesalahan</summary>{{ \Illuminate\Support\Str::limit($st['galat'], 120) }}</details>@elseif ($st['gagal_berturut'] >= 3)<span class="adc-sumber-catatan">Admin sudah diberi tahu otomatis.</span>@endif
<span class="adc-tombol">@if ($bisaUlang)<form method="post" action="{{ route('pengaturan.scrap-now') }}" onsubmit="return confirm('Ambil data sekarang? Proses ini memakai kredit.')">@csrf<button type="submit" class="fd-btn fd-btn-primary">Ambil ulang</button></form>@endif @if ($bisaKonfigurasi && $st['status'] !== 'ok')<a href="#pg-sumber" class="fd-btn-outline">{{ $st['status'] === 'tidak_dikonfigurasi' ? 'Atur sumber' : 'Periksa sumber' }}</a>@endif<a href="/platform/{{ $kode }}" aria-label="Lihat rincian {{ $nama }}" class="fd-link">Lihat rincian</a></span></div>
@endforeach
  </div>
</section>
@if ($dataHistoris)
<details class="card historis-card" @if ($errors->has('kata_kunci_ids*') || $errors->has('platforms*') || $errors->has('kata_kunci_ids') || $errors->has('platforms') || $errors->has('rentang') || $errors->has('mulai') || $errors->has('sampai')) open @endif>
  <summary>Ambil data lama</summary>
  <p>Boleh pilih beberapa kata kunci dan sumber. Rentang tanggal hanya bisa dipastikan untuk X, Facebook, dan Google News. Yang disimpan hanya konten yang memuat kata kunci, paling banyak sampai batas pengambilan data.</p>
  <p>Minggu lalu berarti Senin sampai Minggu sebelumnya (WIB). Bulan lalu berarti satu bulan penuh sebelum bulan ini. Tanggal khusus mencakup tanggal mulai dan tanggal akhir.</p>
  @if ($dataHistoris['aktif'] && $dataHistoris['kataKunci']->isNotEmpty())
  <form class="historis-form" method="post" action="{{ route('ambil-data-historis') }}">
    @csrf
    <fieldset class="historis-pilihan">
      <legend>Kata kunci</legend>
      <div class="historis-kotak">
        <label class="historis-opsi"><input type="checkbox" name="kata_kunci_ids[]" value="semua" @checked(in_array('semua', (array) old('kata_kunci_ids'), true))> Semua kata kunci</label>
        @foreach ($dataHistoris['kataKunci'] as $kata)<label class="historis-opsi"><input type="checkbox" name="kata_kunci_ids[]" value="{{ $kata->id }}" @checked(in_array((string) $kata->id, array_map('strval', (array) old('kata_kunci_ids')), true))> {{ $kata->kata }}</label>@endforeach
      </div>
    </fieldset>
    <fieldset class="historis-pilihan">
      <legend>Sumber</legend>
      <div class="historis-kotak">
        <label class="historis-opsi"><input type="checkbox" name="platforms[]" value="semua" @checked(in_array('semua', (array) old('platforms'), true))> Semua sumber</label>
        @foreach ($dataHistoris['platform'] as $platformHistoris)<label class="historis-opsi"><input type="checkbox" name="platforms[]" value="{{ $platformHistoris->value }}" @checked(in_array($platformHistoris->value, (array) old('platforms'), true))> {{ $platformHistoris === \App\Enums\Platform::MediaOnline ? 'Google News' : $platformHistoris->name }}</label>@endforeach
        @foreach (collect($namaSumber)->except($dataHistoris['platform']->map->value->all()) as $kodeLain => $namaLain)<label class="historis-opsi historis-nonaktif"><input type="checkbox" value="{{ $kodeLain }}" disabled> {{ $namaLain }} (belum bisa diambil per rentang tanggal)</label>@endforeach
      </div>
    </fieldset>
    <p id="historis-bantuan" class="historis-bantuan">Centang satu atau lebih. “Semua” menggantikan pilihan lain.</p>
    <label for="historis-rentang">Rentang tanggal
      <select id="historis-rentang" name="rentang" required>
        <option value="minggu_lalu" @selected(old('rentang', 'minggu_lalu') === 'minggu_lalu')>Minggu lalu</option>
        <option value="bulan_lalu" @selected(old('rentang') === 'bulan_lalu')>Bulan lalu</option>
        <option value="khusus" @selected(old('rentang') === 'khusus')>Tanggal khusus</option>
      </select>
    </label>
    <div class="historis-dates" id="historis-tanggal">
      <label for="historis-mulai">Tanggal mulai
        <input id="historis-mulai" name="mulai" type="date" max="{{ now('Asia/Jakarta')->subDay()->toDateString() }}" value="{{ old('mulai') }}">
      </label>
      <label for="historis-sampai">Tanggal akhir
        <input id="historis-sampai" name="sampai" type="date" max="{{ now('Asia/Jakarta')->subDay()->toDateString() }}" value="{{ old('sampai') }}">
      </label>
    </div>
    <button type="submit" class="fd-btn fd-btn-primary" @disabled($dataHistoris['menunggu'])>Minta pengambilan</button>
    @if ($dataHistoris['menunggu'])
      <p class="historis-bantuan" role="status">Menunggu giliran: {{ count($dataHistoris['menunggu']['kata_kunci_ids'] ?? [$dataHistoris['menunggu']['kata_kunci_id'] ?? 0]) }} kata kunci dan {{ count($dataHistoris['menunggu']['platforms'] ?? [1]) }} sumber, {{ \Carbon\Carbon::parse($dataHistoris['menunggu']['mulai'])->format('d/m/Y') }} sampai {{ \Carbon\Carbon::parse($dataHistoris['menunggu']['sampai'])->format('d/m/Y') }}.</p>
    @endif
  </form>
  @elseif ($dataHistoris['kataKunci']->isEmpty())
    <p>Belum ada kata kunci aktif yang dapat dipilih.</p>
  @else
    <p>{{ auth()->user()->punyaHak(\App\Enums\Hak::AdminKonfigurasi) ? 'Fitur tersedia setelah sumber pengambilan data dan sumber data lama diaktifkan di Sistem › Pengambilan data.' : 'Fitur ini belum tersedia. Hubungi admin.' }}</p>
  @endif
</details>
<script>
(() => {
  document.querySelectorAll('.historis-form select[multiple]').forEach((pilih) => pilih.addEventListener('change', () => {
    const semua = pilih.querySelector('option[value="semua"]');
    if (semua && semua.selected) [...pilih.options].forEach((o) => { if (o !== semua) o.selected = false; });
  }));
  const rentang = document.getElementById('historis-rentang');
  const rentangTanggal = document.getElementById('historis-tanggal');
  if (!rentang || !rentangTanggal) return;
  const tanggal = [...rentangTanggal.querySelectorAll('input')];
  const perbarui = () => {
    const khusus = rentang.value === 'khusus';
    rentangTanggal.hidden = !khusus;
    tanggal.forEach((input) => { input.disabled = !khusus; input.required = khusus; });
  };
  rentang.addEventListener('change', perbarui);
  perbarui();
})();
</script>
@endif
@include('partials.scrap-status')
@endif
