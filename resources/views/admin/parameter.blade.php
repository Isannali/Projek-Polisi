@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Sentimen')
@section('petunjuk', 'Aturan yang dipakai sistem untuk menghitung skor, menentukan level, dan mengurutkan sentimen.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
<style>
  .al-langkah { margin:var(--sp-5) 0 0; scroll-margin-top:var(--tinggi-lompat, 16px); font-size:var(--fs-20); }
  .al-langkah span { color:var(--fd-muted); font-weight:var(--fw-label); }
  .al-alir { display:grid; grid-template-columns:1fr auto 1fr auto 1fr; gap:var(--sp-3); align-items:stretch; }
  .al-kotak { padding:var(--sp-3) var(--sp-4); border:1px solid var(--c-line); border-radius:var(--r-lg); background:#fff; display:grid; gap:var(--sp-1); align-content:start; }
  .al-kotak b { font-size:var(--fs-16); }
  .al-kotak span { font-size:var(--fs-14); color:var(--fd-muted); }
  .al-kotak .al-contoh { margin-top:var(--sp-1); padding:var(--sp-2) var(--sp-3); border-radius:var(--r-md); background:var(--c-blue-soft); color:var(--c-navy); font-size:var(--fs-14); font-weight:var(--fw-label); }
  .al-panah { align-self:center; font-size:var(--fs-20); color:var(--c-ink-2); }
  @media (max-width:760px) { .al-alir { grid-template-columns:1fr; } .al-panah { justify-self:center; transform:rotate(90deg); } }
  .al-tabel { width:100%; max-width:720px; border-collapse:collapse; font-size:var(--fs-14); }
  .al-tabel :is(th, td) { padding:var(--sp-2) var(--sp-3); border-bottom:1px solid var(--c-line-2); text-align:left; vertical-align:top; }
  .al-tabel thead th { font-size:var(--fs-12); color:var(--c-ink-2); font-weight:var(--fw-label); }
  .al-tabel tbody th { font-weight:var(--fw-label); }
  .al-dua { display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:var(--sp-4); margin-top:var(--sp-2); }
  .al-dua h4 { margin:0 0 var(--sp-2); font-size:var(--fs-14); }
</style>
@endpush

@section('isi')
@php
  $namaBobot = ['narasi' => 'Narasi postingan negatif', 'komentar' => 'Komentar negatif', 'share' => 'Interaksi', 'tayangan' => 'Tayangan'];
  $dampak = session('dampak_bobot');
  $labelUrutan = ['level' => 'Level sentimen', 'skor' => 'Skor', 'laju' => 'Seberapa cepat makin ramai', 'postingan' => 'Jumlah postingan'];
@endphp
<div class="pg-admin-params adc-rapat">
  {{-- Bobot skor, Aturan level, dan Bobot urutan digabung (4 Des 2026) supaya alur satu alert terbaca dari atas ke bawah. --}}
  <div class="al-alir" role="list" aria-label="Alur satu sentimen">
    <div class="al-kotak" role="listitem"><b>1 · Hitung skor</b><span>Seberapa negatif dan ramai postingannya.</span><span class="al-contoh">Contoh: skor 62%</span></div>
    <span class="al-panah" aria-hidden="true">→</span>
    <div class="al-kotak" role="listitem"><b>2 · Tentukan level</b><span>Rendah, Sedang, Tinggi, atau Kritis.</span><span class="al-contoh">Skor 62% → Kritis</span></div>
    <span class="al-panah" aria-hidden="true">→</span>
    <div class="al-kotak" role="listitem"><b>3 · Urutkan</b><span>Mana yang tampil paling atas di Ringkasan.</span><span class="al-contoh">Tampil di urutan atas</span></div>
  </div>
  @if ($errors->hasAny(['parameter', 'nilai']))
    <div class="callout bad" role="alert">{{ $errors->first('parameter') ?: $errors->first('nilai') }}</div>
  @endif
  <nav class="fd-pills adc-lompat" aria-label="Langkah">
    <a class="fd-pill" href="#langkah-1">1 · Hitung skor</a>
    <a class="fd-pill" href="#langkah-2">2 · Tentukan level</a>
    <a class="fd-pill" href="#langkah-3">3 · Urutkan</a>
  </nav>

  <h2 class="al-langkah" id="langkah-1">Langkah 1 <span>· Hitung skor</span></h2>
  <section class="card panel adc-grup" id="grup-bobot" aria-labelledby="judul-grup-bobot">
    <div class="panel-head">
      <div>
        <h3 id="judul-grup-bobot">Apa yang paling membuat skor naik?</h3>
        <p class="sub">Makin besar angkanya, makin besar pengaruhnya ke skor. Jumlahnya harus 100%.</p>
        @include('admin._status-hitung-ulang')
      </div>
    </div>
    <div class="bobot-dua">
    <form method="post" action="/admin/bobot-skor" data-bobot id="bobot-form" class="bobot-isian">
      @csrf
      @foreach ($bobotSkor as $k => $b)
        <label class="bobot-baris" for="bobot-{{ $k }}">
          <span>{{ $namaBobot[$k] ?? $k }}<small>Sekarang {{ (int) round($b * 100) }}%</small></span>
          <span class="adc-isian">
            <input id="bobot-{{ $k }}" type="number" name="bobot[{{ $k }}]" value="{{ old('bobot.'.$k, (int) round($b * 100)) }}" min="0" max="100" step="1" required inputmode="numeric">
            <span class="adc-akhiran" aria-hidden="true">%</span>
          </span>
        </label>
      @endforeach
      <p class="bobot-jumlah" data-bobot-total role="status"></p>
      <button class="fd-btn fd-btn-primary" data-bobot-tombol onclick="return confirm('Simpan bobot ini? Level semua sentimen akan dihitung ulang dalam beberapa menit.')">Simpan bobot</button>
    </form>
    <div class="bobot-kanan">
    <div class="bobot-panel" data-bobot-dampak>
      @if ($dampak)
        @include('admin._dampak-bobot', ['dampak' => $dampak])
      @else
        <p class="bobot-kosong">Ubah angka bobot di kiri, atau klik salah satu contoh di bawah. Dampaknya pada level semua sentimen muncul di sini sebelum disimpan.</p>
      @endif
    </div>
    {{-- Keadaan bobot sekarang dan akibat menggeser tiap bobot; dimuat setelah halaman terbuka karena menghitung semua alert. --}}
    <div class="bobot-panel" data-bobot-analisis data-url="/admin/bobot-skor/analisis"><p class="bobot-kosong">Menghitung keadaan sekarang dari semua sentimen…</p></div>
    </div>
    </div>
  </section>

  <h2 class="al-langkah" id="langkah-2">Langkah 2 <span>· Tentukan level</span></h2>
  {{-- Level data negatif dari peringkat nasional (LevelOtomatis::terapkanPeringkat, 8 Desember 2026). --}}
  @php $jatah = \App\Services\Ews\LevelOtomatis::JATAH; @endphp
  <div class="callout" role="note">
    <h4>Level ditetapkan dari peringkat skor</h4>
    <table class="al-tabel">
      <thead><tr><th scope="col">Urutan skor di antara semua data negatif nasional</th><th scope="col">Level</th></tr></thead>
      <tbody>
        <tr><td>{{ $jatah['kritis'] }}% teratas</td><th scope="row">Kritis</th></tr>
        <tr><td>{{ $jatah['tinggi'] }}% berikutnya</td><th scope="row">Tinggi</th></tr>
        <tr><td>{{ 100 - array_sum($jatah) }}% berikutnya</td><th scope="row">Sedang</th></tr>
        <tr><td>{{ $jatah['rendah'] }}% terbawah</td><th scope="row">Rendah</th></tr>
      </tbody>
    </table>
    <p style="margin:10px 0 0">Sentimen positif dan netral tidak diberi level.</p>
  </div>
  @include('admin._parameter-grup', ['kodeGrup' => ['level', 'sentimen', 'komentar', 'lainnya'], 'tanpaGalat' => true])
  @isset($ambang)@include('admin._ambang-interaksi')@endisset

  <h2 class="al-langkah" id="langkah-3">Langkah 3 <span>· Urutkan</span></h2>
  <section class="card panel adc-grup" id="at-urutan" aria-labelledby="at-urutan-judul">
    <div class="panel-head"><div>
      <h3 id="at-urutan-judul">Mana yang tampil paling atas di Ringkasan?</h3>
      <p class="sub">Sentimen yang levelnya tinggi, skornya besar, cepat makin ramai, dan postingannya banyak tampil lebih atas. Level dan skor sentimen tidak berubah. Jumlahnya harus 100%.</p>
    </div></div>
    @error('urutan')<div class="callout bad" role="alert">{{ $message }}</div>@enderror
    <div class="bobot-dua">
      <form method="post" action="/admin/aturan/urutan" class="bobot-isian">
        @csrf
        <div class="at-isi" style="max-width:none">
          @foreach ($kriteria as $k => [$label])
            <label class="bobot-baris" for="at-urutan-{{ $k }}">
              <span>{{ $labelUrutan[$k] ?? $label }}<small>Sekarang {{ $urutan[$k] }}%</small></span>
              <span class="adc-isian"><input id="at-urutan-{{ $k }}" type="number" name="urutan[{{ $k }}]" value="{{ old('urutan.'.$k, $urutan[$k]) }}" min="0" max="100" step="1" required inputmode="numeric"><span class="adc-akhiran" aria-hidden="true">%</span></span>
            </label>
          @endforeach
        </div>
        <div class="at-aksi">
          <button class="fd-btn-outline" formaction="/admin/aturan/urutan/saran">Minta saran</button>
          <button class="fd-btn fd-btn-primary" onclick="return confirm('Simpan setelan ini? Berlaku langsung untuk semua Polda.')">Simpan</button>
        </div>
      </form>
      <div class="bobot-kanan">
        @if (($saran['jenis'] ?? null) === 'urutan')
          @include('admin._saran-aturan', ['jenis' => 'urutan'])
        @else
          <div class="bobot-panel"><p class="bobot-kosong">Angka paling besar = paling menentukan. Sekarang <b>{{ $labelUrutan[array_search(max($urutan), $urutan)] ?? '' }}</b> paling menentukan. Ubah angka di kiri, lalu klik <b>Minta saran</b> untuk melihat apakah 10 sentimen teratas di Ringkasan berubah, sebelum disimpan.</p></div>
        @endif
      </div>
    </div>
  </section>
</div>
<script>
// Bobot: tampilkan jumlahnya dan kunci tombol selama belum tepat 100%.
(() => {
  const form = document.querySelector('[data-bobot]');
  if (!form) return;
  const isian = [...form.querySelectorAll('input[type="number"]')];
  const total = form.querySelector('[data-bobot-total]');
  // Kolom bobot menempel tepat di bawah bilah pill yang juga menempel; tinggi bilah berubah bila pill turun ke baris kedua.
  const lompat = document.querySelector('.adc-lompat');
  const ukur = () => document.documentElement.style.setProperty('--tinggi-lompat', (lompat && getComputedStyle(lompat).position === 'sticky' ? lompat.offsetHeight + 20 : 16) + 'px');
  ukur();
  addEventListener('resize', ukur);
  const panel = document.querySelector('[data-bobot-dampak]');
  let tunda, permintaan;
  // Dampak dihitung ulang tiap bobot diketik (tanpa autonomus); permintaan lama dibatalkan supaya hasil tidak tertukar.
  const pratinjau = () => {
    permintaan?.abort();
    const ini = permintaan = new AbortController();
    fetch('/admin/bobot-skor/pratinjau', { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: ini.signal })
      .then((r) => r.ok ? r.text().then((html) => [r.status, html]) : Promise.reject(r))
      // 202: data dampak masih disiapkan di server; coba lagi selama bobotnya belum diganti.
      .then(([kode, html]) => { panel.innerHTML = html; atur(false); if (kode === 202) tunda = setTimeout(() => { if (permintaan === ini) pratinjau(); }, 3000); })
      .catch((e) => { if (e.name !== 'AbortError') panel.innerHTML = '<p class="bobot-kosong">Dampak belum bisa dihitung. Coba ubah angkanya lagi sebentar lagi.</p>'; })
      // Permintaan yang dibatalkan tidak boleh menghapus tanda milik permintaan penggantinya.
      .finally(() => { if (permintaan === ini) status(''); });
  };
  // Tanda di atas panel selama angka di dalamnya belum cocok dengan bobot yang sedang diketik.
  const status = (teks) => {
    panel.classList.toggle('is-memuat', teks !== '');
    if (teks) panel.dataset.status = teks; else delete panel.dataset.status;
  };
  // Penilaian Autonomus memuat ulang halaman dan butuh sekitar 10 detik; tombolnya memberi tahu sedang bekerja.
  form.addEventListener('submit', (e) => {
    if (!e.submitter?.matches('[formaction$="/dampak"]')) return;
    status('Autonomus sedang menilai, sekitar 10 detik…');
    setTimeout(() => { e.submitter.disabled = true; e.submitter.textContent = 'Sedang menilai…'; });
  });
  const atur = (hitung = true) => {
    const jumlah = isian.reduce((n, i) => n + (Number(i.value) || 0), 0);
    total.textContent = 'Jumlah: ' + jumlah + '%' + (jumlah === 100 ? '' : ' (harus tepat 100%)');
    total.classList.toggle('is-salah', jumlah !== 100);
    document.querySelectorAll('[data-bobot-tombol]').forEach((t) => { t.disabled = jumlah !== 100; });
    if (!hitung) return;
    clearTimeout(tunda);
    permintaan?.abort();
    if (jumlah === 100) { status('Menghitung ulang dampak…'); tunda = setTimeout(pratinjau, 600); }
    else status('Jumlah belum 100%. Dampak di bawah masih dari angka sebelumnya.');
  };
  isian.forEach((i) => i.addEventListener('input', () => atur()));
  atur(false);
  // Analisis keadaan sekarang; tombol skenario mengisi bobotnya ke formulir lalu dampaknya dihitung seperti diketik.
  const analisis = document.querySelector('[data-bobot-analisis]');
  if (analisis) {
    const muatAnalisis = () => fetch(analisis.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then((r) => r.ok ? r.text().then((html) => [r.status, html]) : Promise.reject(r))
      // 202: data masih disiapkan di server; coba lagi sebentar kemudian.
      .then(([kode, html]) => { analisis.innerHTML = html; if (kode === 202) setTimeout(muatAnalisis, 3000); })
      .catch(() => { analisis.innerHTML = '<p class="bobot-kosong">Keadaan sekarang belum bisa dihitung. Muat ulang halaman sebentar lagi.</p>'; });
    muatAnalisis();
    analisis.addEventListener('click', (e) => {
      const tombol = e.target.closest('[data-bobot-isi]');
      if (!tombol) return;
      const bobot = JSON.parse(tombol.dataset.bobotIsi);
      isian.forEach((i) => { const k = i.name.slice(6, -1); if (k in bobot) i.value = bobot[k]; });
      analisis.querySelectorAll('.bobot-coba.is-dipilih').forEach((t) => t.classList.remove('is-dipilih'));
      tombol.classList.add('is-dipilih');
      atur();
      panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }
})();
</script>
@endsection
