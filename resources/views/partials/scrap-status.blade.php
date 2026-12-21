@if (! empty($scrapNow) && $scrapNow['menunggu'] && app(\App\Services\Ingesti\PenarikanSegera::class)->manual())
{{-- Hanya untuk Sekali ambil: ambil cepat melapor di kotak Hasil ambil data. Ambil data sekarang sedang menunggu (di server atau di workflow GitHub): status dipantau di latar belakang, lalu dialog laporan muncul saat selesai. Tidak ada bilah di atas halaman; kemajuan tampil di popover sidebar. Hanya Super Admin (scrapNow null untuk lainnya). --}}
<style>
.ss-dialog { width:440px; max-width:calc(100vw - 32px); max-height:calc(100dvh - 32px); padding:var(--sp-5); border:0; border-radius:var(--r-lg); color:var(--c-navy); }
.ss-dialog::backdrop { background:rgba(11,18,32,.5); }
.ss-dialog h2 { margin:0; font-size:var(--fs-20); font-weight:var(--fw-tebal); }
.ss-dialog .ss-sub { margin:2px 0 var(--sp-3); font-size:var(--fs-13); color:#41507a; }
.ss-dialog table { width:100%; border-collapse:collapse; font-size:var(--fs-14); }
.ss-dialog td { padding:var(--sp-2) 0; border-bottom:1px solid var(--c-line); } .ss-dialog td:last-child { text-align:right; }
.ss-dialog tr.ss-total td { font-weight:var(--fw-tebal); border-bottom:0; }
.ss-dialog ul { margin:var(--sp-3) 0 0; padding-left:var(--sp-5); font-size:var(--fs-13); }
.ss-aksi { display:flex; gap:var(--sp-3); margin-top:var(--sp-4); }
.ss-aksi > * { flex:1; min-height:44px; display:inline-flex; align-items:center; justify-content:center; border-radius:var(--r-md); font-weight:var(--fw-judul); font-size:var(--fs-14); box-sizing:border-box; cursor:pointer; text-decoration:none; }
.ss-aksi button { background:var(--c-navy); color:#fff; border:0; }
.ss-aksi a { background:#fff; color:var(--c-navy); border:1px solid var(--c-navy); }
</style>
<dialog class="ss-dialog" id="ss-dialog" aria-labelledby="ss-judul">
  <h2 id="ss-judul">Laporan scraping topik</h2>
  <p class="ss-sub" id="ss-sub"></p>
  <div id="ss-isi"></div>
  <div class="ss-aksi"><button type="button" id="ss-tutup">Tutup</button><a href="/admin/pengambilan#pg-scraping">Lihat log</a></div>
</dialog>
<script>
(function () {
  var dicoba = 0;
  function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
  function selesai(d) {
    var l = d.laporan, h = '';
    document.getElementById('ss-sub').textContent = (d.kata ? d.kata + ' · ' : '') + (l ? l.mulai + '–' + l.selesai + ' WIB (' + l.durasi_menit + ' menit)' : '');
    if (!l) {
      h = '<p>Selesai. ' + (d.masuk || 0) + ' postingan masuk.</p>';
    } else {
      h = '<table>';
      l.platform.forEach(function (p) { h += '<tr><td>' + esc(p.nama) + '</td><td>' + p.jumlah + '</td></tr>'; });
      h += '<tr class="ss-total"><td>Total masuk</td><td>' + (d.masuk || 0) + '</td></tr></table><ul>';
      h += '<li>Duplikat dilewati: ' + l.duplikat + '</li>';
      h += '<li>Platform gagal: ' + l.gagal.length + (l.gagal.length ? ' (' + esc(l.gagal.join(', ')) + ')' : '') + '</li>';
      if (l.galat) { h += '<li>Galat: ' + esc(l.galat) + '</li>'; }
      h += '</ul>';
    }
    document.getElementById('ss-isi').innerHTML = h;
    document.getElementById('ss-dialog').showModal();
  }
  function periksa() {
    fetch('{{ route('pengaturan.scrap-now.status') }}', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : { sibuk: true }; })
      // Dipotong ambil cepat: tanpa dialog; hasilnya tampil di kotak Hasil ambil data.
      .then(function (d) { if (d.digantikan) { return; } if (!d.sibuk) { selesai(d); } else { jadwalkan(); } })
      .catch(jadwalkan);
  }
  function jadwalkan() {
    dicoba += 1;
    // Berhenti memantau setelah ~40 menit: satu putaran dibatasi {{ \App\Console\Commands\IngestKontenCommand::BATAS_MENIT_SIKLUS }} menit, dan server berhenti melapor sibuk bila prosesnya mati.
    if (dicoba < 600) { setTimeout(periksa, 4000); }
  }
  // Tutup memuat ulang halaman supaya data baru tampil (juga saat dialog ditutup dengan Esc).
  document.getElementById('ss-tutup').addEventListener('click', function () { location.reload(); });
  document.getElementById('ss-dialog').addEventListener('cancel', function () { setTimeout(function () { location.reload(); }, 0); });
  periksa();
})();
</script>
@endif
