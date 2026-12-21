@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Laporan')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/evaluasi-c.css?v={{ filemtime(public_path('assets/css/evaluasi-c.css')) }}">
@endpush

@section('isi')
@php
  // Peran nasional mengunduh laporan bulanan nasional; peran Polda/Polres mengunduh laporan aduan sebulan dalam cakupannya.
  $nasional = $bolehRekap;
  $hariIni = now(\App\Support\Zona::nama());
@endphp
<div class="lp-halaman">
  @if ($tautanLaporan = session('tautan_laporan'))
    <div class="callout" role="status"><b>Tautan laporan {{ $tautanLaporan['label'] }} siap.</b> Berlaku {{ \App\Http\Controllers\Web\LaporanAduanController::BERLAKU_HARI }} hari, bisa dibuka tanpa masuk.
      <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:8px">
        {{-- Tautan panjang dilipat supaya terlihat utuh, tidak terpotong dalam satu baris. --}}
        <textarea id="lp-tautan" readonly rows="3" aria-label="Tautan laporan aduan" onclick="this.select()" style="flex:1 1 100%;min-width:0;margin:0;resize:none;word-break:break-all;field-sizing:content;font:inherit;line-height:1.45">{{ $tautanLaporan['url'] }}</textarea>
        {{-- Tanpa izin papan klip (http atau peramban lama) teksnya dipilih supaya bisa disalin manual. --}}
        <button type="button" class="btn btn-sm btn-primary" onclick="const i=document.getElementById('lp-tautan');i.select();(navigator.clipboard?navigator.clipboard.writeText(i.value):Promise.reject()).then(()=>this.textContent='Tersalin ✓',()=>this.textContent='Tautan dipilih, salin manual')">Salin tautan</button>
        <a class="btn btn-sm btn-ghost" href="{{ $tautanLaporan['url'] }}" target="_blank" rel="noopener">Buka ↗</a>
      </div>
    </div>
  @endif

  {{-- Satu alur: pilihan di kiri, pratinjau di kanan. "Lihat dulu" mengirim formulir ke bingkai, bukan ke tab baru. --}}
  <div class="lp-grid" id="laporan-aduan">
    <form method="post" action="{{ route('laporan.aduan') }}" class="fd-card lp-kartu" aria-label="Buat laporan"
      data-aksi-aduan="{{ route('laporan.aduan') }}" @if ($nasional) data-aksi-bulanan="{{ route('laporan.bulanan') }}" @endif>
      @csrf
      {{-- Dua laporan dengan templat berbeda, jadi dipilih lebih dulu; periode hanya milik laporan aduan. --}}
      <fieldset class="lp-macam"><legend><b class="lp-no">1</b> Pilih laporan</legend><div>
        <label><input type="radio" name="macam" value="aduan" checked><span><b>Laporan aduan</b><small>Harian, mingguan, atau rentang tanggal</small></span></label>
        <label><input type="radio" name="macam" value="bulanan"><span><b>Laporan bulanan</b><small>{{ $nasional ? 'Rekap nasional sebulan' : 'Aduan sebulan di wilayah Anda' }}</small></span></label>
      </div></fieldset>
      <input name="jenis" value="bulan" type="hidden" disabled>

      <div class="lp-langkah">
        <span class="lp-judul-langkah"><b class="lp-no">2</b> Pilih waktu</span>
        <fieldset class="lp-cip lp-periode" data-untuk="hari minggu rentang"><legend>Periode</legend><div>
          <label><input type="radio" name="jenis" value="hari" checked><span>Harian</span></label>
          <label><input type="radio" name="jenis" value="minggu"><span>Mingguan</span></label>
          <label><input type="radio" name="jenis" value="rentang"><span>Rentang tanggal</span></label>
        </div></fieldset>
        <div class="lp-isian-baris">
          <label class="lp-isian" data-untuk="hari minggu" for="lp-tanggal">Tanggal<input id="lp-tanggal" type="date" name="tanggal" value="{{ $hariIni->toDateString() }}" max="{{ $hariIni->toDateString() }}"></label>
          {{-- Bulan dan tahun dipilih terpisah supaya daftarnya tetap pendek walau datanya sudah bertahun-tahun. --}}
          <label class="lp-isian" data-untuk="bulan" for="lp-bulan-angka">Bulan
            <input type="hidden" id="lp-bulan" name="{{ $nasional ? 'bulan' : 'tanggal' }}" value="{{ $hariIni->format('Y-m') }}{{ $nasional ? '' : '-01' }}" data-akhiran="{{ $nasional ? '' : '-01' }}">
            <select id="lp-bulan-angka">@foreach (range(1, 12) as $b)<option value="{{ sprintf('%02d', $b) }}" @selected($b === $hariIni->month)>{{ \Carbon\Carbon::create(2000, $b, 1)->locale('id')->translatedFormat('F') }}</option>@endforeach</select></label>
          <label class="lp-isian" data-untuk="bulan" for="lp-tahun">Tahun<select id="lp-tahun" data-kini="{{ $hariIni->format('Y-m') }}">@foreach (range($hariIni->year, min($tahunAwal, $hariIni->year)) as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></label>
          <label class="lp-isian" data-untuk="rentang" for="lp-dari">Dari tanggal<input id="lp-dari" type="date" name="dari" value="{{ $hariIni->copy()->subDays(6)->toDateString() }}" max="{{ $hariIni->toDateString() }}"></label>
          <label class="lp-isian" data-untuk="rentang" for="lp-sampai">Sampai tanggal<input id="lp-sampai" type="date" name="sampai" value="{{ $hariIni->toDateString() }}" max="{{ $hariIni->toDateString() }}"></label>
        </div>
        <p class="lp-petunjuk" data-untuk="hari">Aduan media sosial pada hari itu: akun, konten, uraian singkat, screenshot, dan tautannya.</p>
        <p class="lp-petunjuk" data-untuk="minggu">Aduan media sosial Senin sampai Minggu pada minggu tanggal yang dipilih.</p>
        <p class="lp-petunjuk" data-untuk="bulan">{{ $nasional ? 'Rekap nasional sebulan: jumlah data per level, sentimen, topik utama, dan penanganannya.' : 'Aduan media sosial sebulan dalam wilayah Anda.' }}</p>
        <p class="lp-petunjuk" data-untuk="rentang">Aduan media sosial di antara dua tanggal, paling panjang {{ \App\Services\Laporan\LaporanAduan::MAKS_HARI }} hari.</p>
      </div>

      {{-- Rekap bulanan nasional selalu memuat semua Polda dan semua tingkat, jadi saringan disembunyikan untuknya. --}}
      <div class="lp-langkah" data-untuk="{{ $nasional ? 'hari minggu rentang' : 'hari minggu bulan rentang' }}">
        <span class="lp-judul-langkah"><b class="lp-no">3</b> Saring <small>(boleh dilewati)</small></span>
        @if ($poldaPilihan->count() > 1)<label class="lp-isian" for="lp-polda">Polda<select id="lp-polda" name="polda" data-cari="Cari Polda"><option value="">Semua Polda</option>@foreach ($poldaPilihan as $p)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endforeach</select></label>@endif
        <fieldset class="lp-cip"><legend>Tingkat urgensi <small>(kalau tidak dipilih, semua ikut)</small></legend><div>@foreach (\App\Services\Laporan\LaporanAduan::kategori() as $kode => $nama)<label><input type="checkbox" name="kategori[]" value="{{ $kode }}"><span>{{ $nama }}</span></label>@endforeach</div></fieldset>
        {{-- Daftar dimuat sesuai waktu dan saringan di atas; berubah saringan = daftar dikosongkan supaya pilihan lama tidak terbawa. --}}
        <fieldset class="lp-cip lp-pilih"><legend>Postingan <small>(kalau tidak dipilih, semua ikut)</small></legend>
          <button type="button" class="fd-btn fd-btn-outline" data-muat-postingan="/laporan/aduan/postingan">Pilih postingan</button>
          <input type="search" id="lp-cari" class="lp-cari" placeholder="Cari di daftar postingan…" aria-label="Cari postingan" aria-controls="lp-postingan" autocomplete="off" hidden>
          <p class="lp-petunjuk" id="lp-cari-kosong" aria-live="polite" hidden>Tidak ada postingan yang cocok dengan pencarian.</p>
          <div id="lp-postingan" class="lp-postingan" role="group" aria-label="Postingan yang dilaporkan" aria-live="polite" hidden></div>
        </fieldset>
      </div>

      <div class="lp-tombol">
        <button type="submit" class="fd-btn fd-btn-primary" name="lihat" value="1" formtarget="lp-pratinjau" data-lihat>Lihat dulu</button>
        <button type="submit" class="fd-btn fd-btn-outline">Unduh PDF</button>
        @unless (auth()->user()->hanyaLihat())<button type="submit" class="fd-btn fd-btn-outline" formaction="/laporan/aduan/tautan" formmethod="post" data-untuk="{{ $nasional ? 'hari minggu rentang' : 'hari minggu bulan rentang' }}">Buat tautan</button>@endunless
      </div>
    </form>

    <section class="fd-card lp-pratinjau" id="lp-pratinjau" aria-label="Tampilan laporan">
      <div class="lp-kosong" id="lp-kosong">
        <svg class="icon" width="28" height="28" aria-hidden="true"><use href="#ic-doc"/></svg>
        <b>Tampilan laporan</b>
        <span>Pilih laporan dan waktunya, lalu klik <b>Lihat dulu</b>. Laporannya tampil di sini sebelum diunduh.</span>
      </div>
      <iframe name="lp-pratinjau" title="Tampilan laporan" hidden></iframe>
    </section>
  </div>
  <p class="lp-catatan">Isi laporan mengikuti wilayah akun Anda. Sentimen dinilai otomatis dan bisa berubah mengikuti data terbaru.</p>
</div>

<style>
  .lp-halaman { display:flex; flex-direction:column; gap:var(--sp-4); }
  .lp-halaman .callout input { width:100%; margin-top:var(--sp-2); }
  .lp-grid { display:grid; grid-template-columns:minmax(320px, 400px) minmax(0, 1fr); gap:var(--sp-4); align-items:start; }
  .lp-kartu { display:flex; flex-direction:column; gap:var(--sp-5); padding:var(--sp-6); margin:0; min-width:0; }
  .lp-langkah { display:flex; flex-direction:column; gap:var(--sp-4); }
  .lp-judul-langkah, .lp-macam > legend { display:flex; align-items:center; gap:var(--sp-2); font-size:var(--fs-16); font-weight:var(--fw-tebal); color:var(--fd-ink); }
  .lp-judul-langkah small { font-weight:var(--fw-isi); color:var(--fd-muted); }
  .lp-no { display:inline-grid; place-items:center; width:24px; height:24px; border-radius:var(--r-pill); background:var(--c-navy); color:#fff; font-size:var(--fs-13); }
  .lp-isian-baris { display:flex; flex-wrap:wrap; gap:var(--sp-3); }
  .lp-isian { display:flex; flex-direction:column; gap:var(--sp-2); flex:1 1 150px; margin:0; font-size:var(--fs-13); line-height:var(--lh-rapat); font-weight:var(--fw-judul); color:var(--c-ink); }
  .lp-langkah > .lp-isian { flex:none; }
  .lp-isian select, .lp-isian input { width:100%; min-height:var(--h-44); }
  .lp-petunjuk { margin:0; font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--fd-muted); }
  .lp-tombol { display:flex; flex-wrap:wrap; gap:var(--sp-2); }
  .lp-tombol .fd-btn { flex:1 1 auto; }
  .lp-tombol .fd-btn-primary { flex-basis:100%; }
  .lp-macam { border:0; margin:0; padding:0; min-width:0; }
  .lp-macam > legend { padding:0; margin-bottom:var(--sp-3); }
  .lp-macam > div { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:var(--sp-2); align-items:stretch; }
  .lp-macam label { position:relative; display:block; width:auto; margin:0; cursor:pointer; }
  .lp-macam input { position:absolute; opacity:0; width:1px; height:1px; }
  .lp-macam span { display:flex; flex-direction:column; gap:2px; width:100%; height:100%; box-sizing:border-box; padding:var(--sp-3) var(--sp-4); border:1.5px solid var(--c-line); border-radius:var(--r-md); background:#fff; }
  .lp-macam span b { font-size:var(--fs-14); color:var(--fd-ink); }
  .lp-macam span small { font-size:var(--fs-12); line-height:var(--lh-isi); color:var(--fd-muted); }
  .lp-macam input:checked + span { background:var(--c-blue-soft); border-color:var(--c-blue); box-shadow:0 0 0 1px var(--c-blue); }
  .lp-macam input:focus-visible + span { outline:2px solid var(--c-blue); outline-offset:2px; }
  .lp-cip { border:0; margin:0; padding:0; min-width:0; }
  .lp-cip legend { padding:0; margin-bottom:var(--sp-2); font-size:var(--fs-13); line-height:var(--lh-rapat); font-weight:var(--fw-judul); color:var(--c-ink); }
  .lp-cip legend small, .lp-isian small { font-size:var(--fs-12); font-weight:var(--fw-isi); color:var(--fd-muted); }
  /* Tombol pilih postingan sebentuk dengan pil di barisnya. */
  .lp-pilih > .fd-btn { min-height:var(--h-40); padding:0 var(--sp-4); border-radius:var(--r-pill); font-size:var(--fs-13); font-weight:var(--fw-label); }
  .lp-cip div { display:flex; flex-wrap:wrap; gap:var(--sp-2); }
  .lp-cip label { position:relative; margin:0; cursor:pointer; }
  .lp-cip input { position:absolute; opacity:0; width:1px; height:1px; }
  .lp-cip span { display:inline-flex; align-items:center; min-height:40px; padding:0 var(--sp-4); border:1px solid var(--c-line); border-radius:var(--r-pill); background:#fff; font-size:var(--fs-13); font-weight:var(--fw-label); color:var(--c-ink); }
  .lp-cip input:checked + span { background:var(--c-blue-soft); border-color:var(--c-blue); color:var(--c-navy); }
  .lp-cip input:focus-visible + span { outline:2px solid var(--c-blue); outline-offset:2px; }
  .lp-cip .lp-postingan { flex-direction:column; flex-wrap:nowrap; gap:0; max-height:420px; overflow:auto; margin-top:var(--sp-2); border:1px solid var(--c-line); border-radius:var(--r-md); }
  .lp-cip .lp-post { display:flex; gap:var(--sp-3); align-items:flex-start; padding:var(--sp-3) var(--sp-3); border-bottom:1px solid var(--c-line-2); }
  .lp-cip .lp-post:last-child { border-bottom:0; }
  .lp-cip .lp-post input { position:static; opacity:1; width:18px; height:18px; flex:none; margin-top:2px; }
  .lp-cip .lp-post span { display:block; min-height:0; padding:0; border:0; border-radius:0; background:none; font-weight:var(--fw-label); line-height:var(--lh-isi); }
  .lp-cip .lp-post b { display:block; color:var(--fd-ink); }
  .lp-cip .lp-post q { display:block; margin:var(--sp-1) 0; padding-left:var(--sp-2); border-left:2px solid var(--c-line); font-weight:var(--fw-isi); font-size:var(--fs-13); color:var(--c-ink-2); quotes:none; }
  .lp-cip .lp-post small { display:block; font-weight:var(--fw-isi); font-size:var(--fs-12); color:var(--fd-muted); }
  .lp-cip .lp-post a { color:var(--c-blue); font-weight:var(--fw-label); }
  .lp-postingan .lp-petunjuk { padding:var(--sp-3); }
  /* Bentuk dan tinggi ikut form.css; di sini hanya membatalkan .lp-cip input yang menyembunyikan kotak centang. */
  .lp-cip .lp-cari { position:static; opacity:1; margin-top:var(--sp-2); }
  .lp-halaman [hidden] { display:none !important; }
  .lp-pratinjau { padding:var(--sp-2); margin:0; position:sticky; top:84px; }
  .lp-pratinjau iframe { display:block; width:100%; height:calc(100vh - 140px); min-height:420px; border:0; border-radius:var(--r-sm); }
  .lp-kosong { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:var(--sp-2); min-height:420px; padding:var(--sp-6); text-align:center; border:2px dashed var(--c-line); border-radius:var(--r-md); color:var(--fd-muted); font-size:var(--fs-14); }
  .lp-kosong > b { font-size:var(--fs-16); color:var(--fd-ink); }
  .lp-kosong span { max-width:36ch; line-height:var(--lh-isi); }
  .lp-catatan { margin:0; font-size:var(--fs-13); color:var(--fd-muted); }
  @media (max-width:1100px) { .lp-grid { grid-template-columns:minmax(0, 1fr); } .lp-pratinjau { position:static; } }
</style>
<script>
  (function () {
    var form = document.querySelector('#laporan-aduan form');
    var token = form.querySelector('[name=_token]');
    // Isian mengikuti periode. Untuk akun nasional, Bulanan mengambil rekap nasional (GET, tanpa token di alamat).
    function atur() {
      var bulanan = form.querySelector('[name=macam]:checked').value === 'bulanan';
      var jenis = bulanan ? 'bulan' : form.querySelector('.lp-periode [name=jenis]:checked').value;
      form.querySelector('input[type=hidden][name=jenis]').disabled = !bulanan;
      var rekap = jenis === 'bulan' && !!form.dataset.aksiBulanan;
      form.querySelectorAll('[data-untuk]').forEach(function (el) {
        el.hidden = el.dataset.untuk.split(' ').indexOf(jenis) < 0;
        (el.matches('button') ? [el] : el.querySelectorAll('input, select')).forEach(function (i) { i.disabled = el.hidden; });
      });
      form.action = rekap ? form.dataset.aksiBulanan : form.dataset.aksiAduan;
      form.method = rekap ? 'get' : 'post';
      token.disabled = rekap;
    }
    // Bulan + tahun digabung ke satu isian; bulan yang belum tiba pada tahun berjalan tidak bisa dipilih.
    var bulan = document.getElementById('lp-bulan-angka'), tahun = document.getElementById('lp-tahun'), gabung = document.getElementById('lp-bulan');
    function aturBulan() {
      var kini = tahun.dataset.kini.split('-');
      Array.prototype.forEach.call(bulan.options, function (o) { o.disabled = tahun.value === kini[0] && o.value > kini[1]; });
      if (bulan.selectedOptions[0].disabled) bulan.value = kini[1];
      gabung.value = tahun.value + '-' + bulan.value + gabung.dataset.akhiran;
    }
    bulan.addEventListener('change', aturBulan); tahun.addEventListener('change', aturBulan); aturBulan();
    form.querySelectorAll('[name=jenis], [name=macam]').forEach(function (r) { r.addEventListener('change', atur); });
    atur();
    // Pilih postingan: daftar diambil sesuai isian saat itu; isian lain berubah = daftar dikosongkan.
    var muat = form.querySelector('[data-muat-postingan]'), kotak = document.getElementById('lp-postingan');
    // Cari hanya menyembunyikan baris; baris tercentang yang tersembunyi tetap ikut terkirim.
    var cari = document.getElementById('lp-cari'), cariKosong = document.getElementById('lp-cari-kosong');
    function saring() {
      var kata = cari.value.trim().toLocaleLowerCase(), baris = kotak.querySelectorAll('.lp-post'), tampil = 0;
      baris.forEach(function (b) { b.hidden = b.textContent.toLocaleLowerCase().indexOf(kata) < 0; if (!b.hidden) tampil++; });
      cari.hidden = !baris.length;
      cariKosong.hidden = !baris.length || tampil > 0;
      kotak.hidden = !kotak.innerHTML || !cariKosong.hidden;
    }
    cari.addEventListener('input', saring);
    cari.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    muat.addEventListener('click', function () {
      muat.disabled = true; muat.textContent = 'Memuat postingan…';
      fetch(muat.dataset.muatPostingan, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { if (!r.ok) throw r; return r.text(); })
        .then(function (html) { kotak.innerHTML = html; cari.value = ''; saring(); muat.textContent = 'Muat ulang daftar'; })
        .catch(function () { muat.textContent = 'Gagal memuat, coba lagi'; })
        .finally(function () { muat.disabled = false; });
    });
    form.addEventListener('change', function (e) {
      if (e.target.closest('.lp-pilih')) return;
      kotak.innerHTML = ''; cari.value = ''; saring(); muat.textContent = 'Pilih postingan';
    });
    form.querySelector('[data-lihat]').addEventListener('click', function () {
      // Pratinjau tanpa bilah alat dan daftar halaman penampil PDF, selebar bingkai; alamat unduhan tidak ikut berubah.
      this.formAction = form.action + '#toolbar=0&navpanes=0&view=FitH';
      document.getElementById('lp-kosong').hidden = true;
      form.parentNode.querySelector('iframe').hidden = false;
      if (window.matchMedia('(max-width:1100px)').matches) document.getElementById('lp-pratinjau').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  })();
</script>
@endsection
