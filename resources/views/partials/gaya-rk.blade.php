<style>
/* Satu layar tanpa gulir di desktop: baris angka di atas, lalu kurva | yang didahulukan | peta + wilayah. Tiap fakta
   hanya muncul sekali; rincian lain dibuka lewat dialog "Rincian data". */
.rk-bars { grid-template-columns:minmax(0,1fr) 72px minmax(40px,auto); padding:var(--sp-1) 0; font-size:var(--fs-14); }
.rk-layar { display:flex; flex-direction:column; gap:var(--sp-4); min-width:0; }
.rk-angka { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:var(--sp-4); }
.rk-utama { display:grid; grid-template-columns:minmax(0,1fr); gap:var(--sp-4); }
.rk-angka > *, .rk-utama > * { min-width:0; }
.rk-kartu { display:flex; flex-direction:column; gap:var(--sp-3); padding:var(--sp-4) var(--sp-5); } .rk-angka .rk-kartu { gap:var(--sp-2); padding:var(--sp-4) var(--sp-4); }
.rk-kepala { display:flex; align-items:center; justify-content:space-between; gap:var(--sp-2) var(--sp-3); }
.rk-kartu h2 { margin:0; font-family:inherit; font-size:var(--fs-16); font-weight:var(--fw-tebal); line-height:var(--lh-rapat); }
.rk-kartu h2 small { display:block; font-size:var(--fs-12); font-weight:var(--fw-label); color:var(--fd-muted); }
.rk-tautan { flex:none; min-height:32px; padding:0 var(--sp-3); border:1px solid var(--fd-line); border-radius:var(--r-pill); background:#fff; color:var(--fd-ink); font:inherit; font-size:var(--fs-13); font-weight:var(--fw-judul); cursor:pointer; white-space:nowrap; }
.rk-tautan:hover { border-color:var(--fd-ink); } .rk-tautan.is-ikon { width:20px; min-height:20px; height:20px; padding:0; margin-left:var(--sp-1); font-size:var(--fs-12); vertical-align:2px; color:var(--fd-muted); }
/* Ikon 20px, area ketuk 44px: di tablet/ponsel ketukan yang meleset sedikit tetap membuka penjelasan. */
.rk-tautan.is-ikon { position:relative; } .rk-tautan.is-ikon::after { content:''; position:absolute; inset:-12px; border-radius:50%; }
.rk-teks { font-size:var(--fs-13); padding:0; border:0; background:none; color:var(--fd-blue); font:inherit; font-weight:var(--fw-judul); cursor:pointer; } .rk-teks:hover { color:var(--fd-blue-dark); }
/* Empat kartu angka beranatomi sama: judul, angka besar + keterangan, bar bertumpuk, legenda. */
.rk-nilai span { flex:1 1 90px; min-width:0; } .rk-kepala { flex-wrap:wrap; } .rk-kepala a { white-space:nowrap; }
.rk-nilai { display:flex; flex-wrap:wrap; align-items:center; gap:var(--sp-1) var(--sp-3); min-height:30px; margin:0; font-size:var(--fs-13); line-height:var(--lh-rapat); color:var(--fd-muted); }
.rk-nilai b { flex:none; font-family:var(--font-angka); font-size:var(--fs-28); font-weight:var(--fw-judul); line-height:var(--lh-angka); letter-spacing:-.02em; color:var(--fd-ink); }
.rk-nilai.is-naik b { color:var(--c-kritis-tx); } .rk-nilai.is-turun b { color:var(--c-rendah-tx); }
.rk-tumpuk { flex:none; display:flex; gap:2px; height:8px; border-radius:var(--r-pill); overflow:hidden; background:var(--c-line-2); } .rk-tumpuk i { display:block; height:100%; }
.rk-legenda { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:2px var(--sp-3); margin:0; font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--fd-muted); }
.rk-legenda > * { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; } .fd .rk-legenda a { color:var(--fd-muted); text-decoration:none; } .rk-legenda a:hover { text-decoration:underline; }
.rk-legenda b { font-family:var(--font-angka); color:var(--fd-ink); }
.rk-legenda i, .rk-kecil i { display:inline-block; width:8px; height:8px; border-radius:50%; margin-right:var(--sp-1); }
.rk-kecil { margin:0; font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--fd-muted); }
/* Panel kendali: kartu putih tempat kurva dan putusan (gaya sama dengan grafik tren topik). */
.rk-kendali { display:flex; flex-direction:column; gap:var(--sp-2); padding:var(--sp-5) var(--sp-5); border-radius:var(--r-lg); background:#fff; color:var(--fd-ink); box-shadow:var(--sh-1); }
.rk-kendali-kepala { display:flex; align-items:center; justify-content:space-between; gap:var(--sp-3); min-height:28px; }
.rk-eyebrow { margin:0; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:var(--fs-12); font-weight:var(--fw-judul); letter-spacing:.08em; text-transform:uppercase; color:var(--fd-muted); }
.fd a.rk-pil { flex:none; display:inline-flex; align-items:center; min-height:28px; padding:0 var(--sp-3); border:1px solid var(--c-line); border-radius:var(--r-pill); color:var(--fd-ink); font-size:var(--fs-12); font-weight:var(--fw-judul); white-space:nowrap; }
.fd a.rk-pil:hover { background:var(--c-bg); }
/* Judul alert yang panjang turun ke baris kedua, baru dipotong; judul lengkap ada di title. */
.rk-kendali h2 { margin:0; font-family:inherit; font-size:var(--fs-16); line-height:var(--lh-rapat); font-weight:var(--fw-judul); color:var(--fd-ink); display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.rk-putus { display:flex; flex-wrap:wrap; align-items:baseline; gap:2px var(--sp-3); margin:0 0 var(--sp-1); font-size:var(--fs-13); color:var(--fd-muted); }
/* Status arah (Memanas, Stabil, …) berupa pil di sebelah judul, bukan baris besar sendiri. */
.rk-judul-baris { display:flex; align-items:center; justify-content:space-between; gap:var(--sp-3); } .rk-judul-baris h2 { min-width:0; }
.rk-status { flex:none; display:inline-flex; align-items:center; gap:var(--sp-2); min-height:26px; padding:0 var(--sp-3); border-radius:var(--r-pill); background:var(--c-bg); font-size:var(--fs-13); font-weight:var(--fw-tebal); line-height:var(--lh-angka); white-space:nowrap; }
.rk-status::before { content:''; width:8px; height:8px; border-radius:50%; background:currentColor; }
.rk-status.is-tangani { color:var(--c-kritis-tx); background:var(--c-kritis-bg); } .rk-status.is-pantau { color:var(--c-tinggi-tx); background:var(--c-tinggi-bg); } .rk-status.is-mereda { color:var(--c-rendah-tx); background:var(--c-rendah-bg); } .rk-status.is-tahan, .rk-status.is-tunggu { color:var(--c-ink-2); }
.rk-putusan { font-size:var(--fs-28); line-height:var(--lh-rapat); font-weight:var(--fw-tebal); letter-spacing:-.02em; white-space:nowrap; }
.rk-putusan.is-tangani { color:var(--c-kritis-tx); } .rk-putusan.is-pantau { color:var(--c-tinggi-tx); } .rk-putusan.is-mereda { color:var(--c-rendah-tx); } .rk-putusan.is-tahan, .rk-putusan.is-tunggu { color:var(--c-ink-2); }
/* Kurva gabungan: asal perubahan 24 jam dan pendorongnya (wilayah, alert). */
.rk-sumber { margin:0; font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--c-ink-2); } .rk-sumber b { color:var(--c-tinggi-tx); font-weight:var(--fw-judul); }
.rk-dorong { display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:var(--sp-2) var(--sp-5); font-size:var(--fs-13); }
.rk-dorong h3 { margin:0 0 2px; font-size:var(--fs-12); font-weight:var(--fw-judul); letter-spacing:.06em; text-transform:uppercase; color:var(--fd-muted); }
.rk-dorong ol { list-style:none; margin:0; padding:0; }
.rk-dorong li { display:flex; align-items:baseline; justify-content:space-between; gap:var(--sp-3); min-height:24px; }
.rk-dorong li > :first-child { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.fd .rk-dorong a { color:var(--fd-ink); text-decoration:underline; } .rk-dorong b { flex:none; color:var(--c-tinggi-tx); font-variant-numeric:tabular-nums; }
#rk-skor-asal { width:min(440px, calc(100vw - 32px)); margin:auto; }
.rk-skor-asal { padding:var(--sp-5) var(--sp-6); border:0; border-radius:var(--r-lg); box-shadow:var(--sh-3); font-size:var(--fs-14); line-height:var(--lh-isi); color:var(--fd-ink); }
.rk-skor-asal::backdrop { background:rgba(15,23,42,.35); }
.rk-skor-asal h3 { margin:0 0 var(--sp-2); font-size:var(--fs-16); } .rk-skor-asal p { margin:0; color:var(--fd-muted); }
.rk-skor-asal ul { list-style:none; margin:var(--sp-3) 0; padding:0; } .rk-skor-asal li { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:baseline; gap:2px var(--sp-3); padding:var(--sp-2) 0; border-top:1px solid var(--c-line-2); }
.rk-skor-asal li > span { display:grid; flex:1; min-width:0; } .rk-skor-asal li > small { flex-basis:100%; } .rk-skor-asal small { font-weight:var(--fw-isi); color:var(--fd-muted); } .rk-skor-asal strong { white-space:nowrap; }
.rk-kaki { display:flex; align-items:center; justify-content:space-between; gap:var(--sp-2) var(--sp-4); font-size:var(--fs-13); color:var(--fd-muted); }
.rk-jejak { flex:1; min-width:0; display:flex; flex-wrap:wrap; align-items:center; gap:var(--sp-2); margin:0; } .rk-jejak b { color:var(--fd-ink); }
.fd .rk-kaki > a { flex:none; color:var(--fd-blue); font-weight:var(--fw-judul); text-decoration:underline; white-space:nowrap; }
/* Huruf di dalam kurva disamakan supaya tetap terbaca setelah kanvas menyesuaikan lebar kartu. */
.rk-kendali svg.gj text { font-size:var(--fs-12); }
/* Yang perlu didahulukan */
.rk-saw { list-style:none; margin:0; padding:0; display:flex; flex-direction:column; }
.rk-saw-baris { display:grid; grid-template-columns:22px minmax(0,1fr); gap:var(--sp-2); align-items:start; padding:var(--sp-2) var(--sp-2); border-radius:var(--r-md); border-top:1px solid var(--c-bg); text-decoration:none; }
.fd a.rk-saw-baris { color:var(--fd-ink); } .rk-saw li:first-child .rk-saw-baris { border-top:0; }
.rk-saw-baris:hover { background:var(--c-bg-2); } .rk-saw-baris.is-dipilih { background:var(--c-blue-soft); }
.rk-saw-no { font-family:var(--font-angka); font-size:var(--fs-14); font-weight:var(--fw-judul); color:var(--fd-muted); text-align:center; }
.rk-saw-isi { min-width:0; display:flex; flex-direction:column; gap:var(--sp-1); }
.rk-saw-isi b { font-size:var(--fs-14); line-height:var(--lh-rapat); display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.rk-saw-isi small { font-size:var(--fs-12); color:var(--fd-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.rk-gulir { max-height:340px; overflow:auto; }
.rk-pilih { flex:none; display:inline-flex; padding:var(--sp-1); border-radius:var(--r-pill); background:var(--c-bg); } .rk-pilih label { cursor:pointer; }
.rk-pilih input { position:absolute; opacity:0; pointer-events:none; }
.rk-pilih span { display:block; padding:var(--sp-1) var(--sp-3); border-radius:var(--r-pill); font-size:var(--fs-13); font-weight:var(--fw-judul); line-height:var(--lh-rapat); color:var(--fd-muted); white-space:nowrap; }
.rk-pilih input:checked + span { background:#fff; color:var(--fd-ink); box-shadow:var(--sh-0); }
.rk-pilih input:focus-visible + span { outline:2px solid var(--fd-blue); outline-offset:1px; }
/* Layar sentuh: jalur 40px dengan pil yang mengisinya (sebelumnya pil 26px di jalur 50px); area ketuk tetap 44px lewat ::after. */
@media (pointer:coarse) {
  .app-body .rk-pilih label:has(> input[type="radio"]) { position:relative; min-height:0; gap:0; }
  .app-body .rk-pilih label:has(> input[type="radio"])::after { content:""; position:absolute; inset:-5px 0; }
  .rk-pilih span { padding:var(--sp-2) var(--sp-4); font-size:var(--fs-14); line-height:18px; }
}
/* Dipakai /keputusan: pilihan berupa tautan (periode), dan kartu dua tampilan a/b yang bertukar tanpa skrip. */
.fd .rk-pilih a { text-decoration:none; } .rk-pilih a[aria-current] span { background:#fff; color:var(--fd-ink); box-shadow:var(--sh-0); }
.rk-tukar:has(input[value="a"]:checked) [data-rk-isi="b"], .rk-tukar:has(input[value="b"]:checked) [data-rk-isi="a"] { display:none; }
.rk-sebaran-isi { display:flex; flex-direction:column; gap:var(--sp-3); flex:1 1 auto; min-height:0; }
.rk-sebaran:has(input[value="wilayah"]:checked) [data-rk-sebaran="peta"], .rk-sebaran:has(input[value="peta"]:checked) [data-rk-sebaran="wilayah"] { display:none; }
/* Di kartu sempit nama wilayah diberi ruang lebih supaya tidak terpotong dua baris. */
.rk-sebaran .rk-bars { grid-template-columns:minmax(0,1fr) 64px minmax(24px,auto); }
#rk-peta { height:220px; border-radius:var(--r-md); overflow:hidden; background:var(--c-line-2); z-index:0; }
/* Rincian data: dialog, supaya halamannya sendiri tidak perlu digulir. */
.rk-dialog { width:min(1100px,94vw); max-height:88dvh; padding:var(--sp-5); border:0; border-radius:var(--r-lg); background:var(--fd-bg, var(--c-bg)); color:var(--fd-ink); }
.rk-dialog::backdrop { background:rgba(11,18,32,.5); }
/* Kepala menempel saat digulir supaya tombol Tutup selalu terjangkau; margin negatif menutup padding dialog. */
.rk-dialog-kepala { position:sticky; top:-20px; z-index:2; display:flex; align-items:center; justify-content:space-between; gap:var(--sp-3); margin:calc(var(--sp-5) * -1) calc(var(--sp-5) * -1) var(--sp-4); padding:var(--sp-4) var(--sp-5) var(--sp-3); background:var(--fd-bg, var(--c-bg)); border-bottom:1px solid var(--fd-line, var(--c-line)); } .rk-dialog-kepala h2 { margin:0; font-family:inherit; font-size:var(--fs-20); font-weight:var(--fw-tebal); }
.rk-dialog > section, .rk-dialog > .pc-dua { margin-top:var(--sp-4); scroll-margin-top:84px; }
/* Kartu tingginya berbeda: disusun mengalir dalam dua kolom supaya tidak ada ruang kosong di bawah kartu pendek. */
.rk-dialog .pc-dua { display:block; columns:2; column-gap:var(--sp-4); } .rk-dialog .pc-dua > section { break-inside:avoid; margin:0 0 var(--sp-4); }
.rk-dialog .rk-bars { grid-template-columns:minmax(0,38%) minmax(0,1fr) minmax(40px,auto); }
@media (max-width:760px) { .rk-dialog .pc-dua { columns:1; } }
@media (max-width:760px) { .rk-angka { grid-template-columns:minmax(0,1fr); } }
@media (min-width:1100px) {
  .rk-angka { grid-template-columns:none; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr); }
}
/* Desktop yang cukup tinggi: seluruh halaman pas satu layar; kurva, peta, dan daftar mengisi sisa tinggi. Daftar yang
   lebih panjang dari kartunya digulir di dalam kartu. Layar lebih kecil kembali ke tumpukan biasa. */
@media (min-width:1100px) and (min-height:620px) {
  .app-content:has(> .rk-layar) { height:100dvh; min-height:0; padding-bottom:var(--sp-4); overflow:hidden; display:flex; flex-direction:column; }
  .app-content:has(> .rk-layar) > * { flex:none; }
  .app-content > .rk-layar { flex:1 1 0; min-height:0; }
  .rk-utama { flex:1 1 0; min-height:0; grid-template-rows:minmax(0,1fr); } .rk-utama > * { min-height:0; }
  /* Kurva tidak boleh tergencet habis oleh kotak angka dan daftar di kartu yang sama: tingginya dijaga, sisanya digulir di dalam kartu. */
  .rk-kendali { overflow-y:auto; }
  .rk-kendali svg.gj { flex:1 0 170px; min-height:170px; height:auto !important; } .rk-kendali .gj-kosong { flex:1; }
  .rk-gulir { flex:1 1 0; min-height:0; max-height:none; }
  #rk-peta { flex:1 1 0; min-height:0; height:auto; }
}
/* Layar desktop yang pendek (laptop 1366×768): yang bukan inti mengalah supaya kurva tetap terbaca. Sub judul halaman,
   footer, dan baris keterangan di atas judul grafik disembunyikan; tombol "Grafik gabungan" naik ke sebelah judul. */
@media (min-width:1100px) and (min-height:620px) and (max-height:800px) {
  .app-content:has(> .rk-layar) .fd-subjudul, .app-main:has(.rk-layar) .app-footer { display:none; }
  .rk-angka .rk-kartu { gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); } .rk-nilai { min-height:26px; } .rk-nilai b { font-size:var(--fs-28); }
  .rk-kendali { position:relative; padding:var(--sp-4) var(--sp-5); }
  .rk-kendali-kepala { position:absolute; top:12px; right:18px; min-height:0; } .rk-kendali-kepala .rk-eyebrow { display:none; }
  .rk-kendali-kepala + h2 { padding-right:132px; }
}
/* Rincian data dalam angka (4 Des 2026). */
.rk-angka-tiga { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); border:1px solid var(--fd-line); border-radius:var(--r-md); overflow:hidden; margin-top:var(--sp-1); }
.rk-angka-tiga > div { display:flex; flex-direction:column; justify-content:space-between; gap:var(--sp-1); padding:var(--sp-3) var(--sp-4); border-left:1px solid var(--fd-line); }
.rk-angka-tiga > div:first-child { border-left:0; }
.rk-angka-tiga span { color:var(--fd-muted); font-size:var(--fs-12); }
.rk-angka-tiga strong { font-size:var(--fs-28); font-weight:var(--fw-tebal); letter-spacing:-.01em; font-variant-numeric:tabular-nums; color:var(--fd-ink); }
.rk-angka-tiga strong.is-teks { font-size:var(--fs-20); color:var(--fd-muted); }
.rk-angka-tiga small { font-size:var(--fs-13); color:var(--fd-muted); font-weight:var(--fw-label); }
.rk-dialog .is-naik { color:var(--c-kritis-tx); } .rk-dialog .is-turun { color:var(--c-rendah-tx); }
.rk-ubah-judul { margin:var(--sp-4) 0 var(--sp-2); font-size:var(--fs-14); font-weight:var(--fw-label); color:var(--fd-ink); } .rk-ubah-judul span { color:var(--fd-muted); font-weight:var(--fw-label); }
.rk-ubah { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:var(--sp-2); margin:0 0 var(--sp-3); padding:0; list-style:none; }
.rk-ubah li { display:flex; justify-content:space-between; align-items:baseline; gap:var(--sp-2); padding:var(--sp-3) var(--sp-3); border:1px solid var(--fd-line); border-radius:var(--r-md); font-size:var(--fs-13); }
.rk-ubah li small { color:var(--fd-muted); font-size:var(--fs-12); }
.rk-ubah b { font-variant-numeric:tabular-nums; }
/* Rincian data dirapikan (4 Des 2026): level dan hasil sebagai cip berwarna, aturan nilai dilipat. */
.rk-lvl { display:inline-block; padding:2px var(--sp-3); border-radius:var(--r-pill); font-size:var(--fs-12); font-weight:var(--fw-judul); white-space:nowrap; background:var(--c-bg); color:var(--c-ink-2); }
.rk-lvl.is-kritis { background:var(--c-kritis-bg); color:var(--c-kritis-tx); } .rk-lvl.is-tinggi { background:var(--c-tinggi-bg); color:var(--c-tinggi-tx); } .rk-lvl.is-sedang { background:var(--c-sedang-bg); color:var(--c-tinggi-tx); } .rk-lvl.is-rendah { background:var(--c-rendah-bg); color:var(--c-rendah-tx); }
.rk-hasil-cip { display:inline-flex; align-items:center; gap:var(--sp-2); font-weight:var(--fw-label); white-space:nowrap; } .rk-hasil-cip::before { content:''; width:8px; height:8px; border-radius:50%; background:var(--w); }
.rk-aturan { margin-top:var(--sp-2); font-size:var(--fs-13); } .rk-aturan summary { cursor:pointer; color:var(--c-blue); font-weight:var(--fw-label); } .rk-aturan p { margin:var(--sp-2) 0 0; max-width:80ch; }
.rk-dialog .pc-tabel th, .rk-dialog .pc-tabel td { padding:var(--sp-2) var(--sp-3); vertical-align:middle; }
.rk-dialog [hidden] { display:none !important; }
.rk-dialog td.is-naik::before { content:'▲ '; font-size:var(--fs-12); } .rk-dialog td.is-turun::before { content:'▼ '; font-size:var(--fs-12); }
@media (max-width:760px) {
  .rk-angka-tiga { grid-template-columns:1fr; } .rk-angka-tiga > div { border-left:0; border-top:1px solid var(--fd-line); } .rk-angka-tiga > div:first-child { border-top:0; }
  .rk-ubah { grid-template-columns:repeat(2, minmax(0, 1fr)); }
  /* Ponsel: kotak angka jadi satu baris (label kiri, angka kanan); tabel dialog jadi kartu ringkas, bukan satu sel per baris. */
  .rk-dialog .rk-angka-tiga > div { flex-direction:row; align-items:baseline; justify-content:space-between; gap:var(--sp-3); padding:var(--sp-3) var(--sp-4); }
  .rk-dialog .rk-angka-tiga strong { font-size:var(--fs-20); text-align:right; white-space:nowrap; }
  .rk-dialog .rk-tk tbody tr { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:var(--sp-2) var(--sp-3); align-items:baseline; padding:var(--sp-3) 0; }
  .rk-dialog .rk-tk th, .rk-dialog .rk-tk td { padding:0; }
  .rk-dialog .rk-tk tbody th { grid-column:1 / -1; }
  .rk-dialog .rk-tk td.rk-k-atas { display:flex; flex-direction:column; align-items:flex-start; justify-content:space-between; align-self:stretch; gap:var(--sp-1); text-align:left; }
  .rk-dialog .rk-tk td.rk-k-atas::before { font-size:var(--fs-12); }
  .rk-dialog .rk-tk td.rk-k-polos { display:block; text-align:left; font-size:var(--fs-13); }
  .rk-dialog .rk-tk td.rk-k-polos::before { content:none; }
  .rk-dialog .rk-tk td.rk-k-tujuan { grid-column:1 / 3; grid-row:2; color:var(--fd-muted); }
  .rk-dialog .rk-tk td.rk-k-hasil { grid-column:3; grid-row:2; justify-self:end; }
  .rk-dialog .rk-tk-prakira tbody tr { grid-template-columns:20px auto minmax(0,1fr); }
  .rk-dialog .rk-tk-prakira tbody th { grid-column:2 / -1; }
  .rk-dialog .rk-tk td.rk-k-no { font-size:var(--fs-14); font-weight:var(--fw-judul); color:var(--fd-muted); }
  .rk-dialog .rk-tk td.rk-k-lvl { grid-column:2; }
  .rk-dialog .rk-tk td.rk-k-arah { grid-column:3; text-align:right; }
  .rk-dialog .rk-tk td.rk-k-arah.is-naik::before { content:'▲ '; font-size:var(--fs-12); color:inherit; }
  .rk-dialog .rk-tk td.rk-k-arah.is-turun::before { content:'▼ '; font-size:var(--fs-12); color:inherit; }
  .rk-dialog .rk-tk tfoot { display:block; }
  .rk-dialog .rk-tk tfoot tr { display:flex; justify-content:space-between; gap:var(--sp-3); padding:var(--sp-3) 0 0; border-top:2px solid var(--fd-line); border-bottom:0; }
  .rk-dialog .rk-tk tfoot tr > * { border:0; }
}
@media (max-width:480px) { .rk-ubah { grid-template-columns:minmax(0,1fr); } }
.rk-putus > span { font-size:var(--fs-16); color:var(--fd-ink); }
.rk-sumber-blok { display:flex; flex-direction:column; gap:var(--sp-2); }
.rk-sumber-judul { margin:var(--sp-2) 0 0; font-size:var(--fs-12); font-weight:var(--fw-judul); letter-spacing:.06em; text-transform:uppercase; color:var(--fd-muted); }
.rk-sumber-kotak { list-style:none; margin:0; padding:0; display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:var(--sp-2); }
.rk-sumber-kotak li { display:flex; flex-direction:column; gap:2px; padding:var(--sp-3) var(--sp-3); border-radius:var(--r-md); background:var(--c-bg); }
.rk-sumber-kotak b { font-size:var(--fs-20); font-weight:var(--fw-tebal); line-height:var(--lh-rapat); font-variant-numeric:tabular-nums; color:var(--fd-ink); }
.rk-sumber-kotak span { min-width:0; overflow-wrap:anywhere; font-size:var(--fs-13); color:var(--fd-muted); }
.rk-alasan { margin:0; font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--c-ink-2); } .rk-alasan b { color:var(--fd-ink); }
.rk-sumber-kotak .is-naik b { color:var(--c-tinggi-tx); } .rk-sumber-kotak .is-turun b { color:var(--c-rendah-tx); } .rk-sumber-kotak .is-nol b { color:var(--c-ink-2); }
.rk-cara-baca { color:var(--fd-muted); }
@media (max-width:760px) { .rk-sumber-kotak { grid-template-columns:repeat(2, minmax(0,1fr)); } }
/* Ringkasan (aturan pengguna, 4-5 Des 2026): dari lebar tablet ke atas HALAMAN tidak pernah digulir, pas satu layar pada
   tinggi berapa pun. Kartu grafik dan daftar boleh digulir di dalam kartunya sendiri. Grafik memakai ukuran aslinya
   (tidak ditarik mengisi ruang), supaya tidak ada bidang kosong di atas dan bawahnya dan hurufnya tidak mengecil. */
@media (min-width:1100px) {
  .app-content:has(> .rk-ringkasan) { height:100dvh; min-height:0; padding-bottom:var(--sp-4); overflow-x:clip; overflow-y:auto; display:flex; flex-direction:column; }
  .app-content:has(> .rk-ringkasan) > * { flex:none; }
  .app-content > .rk-ringkasan { flex:1 1 0; min-height:0; } /* muat: pas satu layar; tidak muat: halaman yang digulir, bukan kartu yang saling menindih */
  .rk-ringkasan .rk-gulir { flex:1 1 0; min-height:0; }
  .rk-ringkasan #rk-peta { flex:1 1 0; min-height:0; height:auto; }
}
@media (min-width:761px) {
  .rk-ringkasan .rk-kendali, .rk-ringkasan .rk-gulir { flex-wrap:nowrap; overflow-x:hidden; overflow-y:auto; overscroll-behavior:contain; scrollbar-width:thin; } .rk-ringkasan .rk-kendali { scrollbar-color:rgba(15,23,42,.25) transparent; }
  .rk-ringkasan .rk-kendali { container-type:inline-size; } .rk-ringkasan .rk-sumber-blok, .rk-ringkasan .rk-kendali > .rk-sumber, .rk-ringkasan .rk-dorong { order:1; } .rk-ringkasan .rk-kendali > *, .rk-ringkasan .rk-gulir > * { flex:none; width:100%; min-width:0; box-sizing:border-box; }
  .rk-ringkasan .rk-kendali svg.gj { flex:none; height:auto; } .rk-ringkasan .rk-kendali .gj-kosong { padding:var(--sp-2) 0; }
  /* kartu sempit: kotak 24 jam jadi 2 x 2 supaya namanya tidak meluber keluar kotak */
  @container (max-width:620px) { .rk-ringkasan .rk-sumber-kotak { grid-template-columns:repeat(2, minmax(0,1fr)); } }
  .rk-ringkasan .rk-gulir { display:flex; flex-direction:column; max-height:none; }
}
/* Layar yang tidak tinggi (laptop sampai monitor 1080p dengan bilah peramban): yang bukan inti mengalah supaya kurva tetap terbaca.
   Sub judul halaman, footer, dan baris keterangan di atas judul kurva disembunyikan; tombol "Kurva gabungan" naik ke sebelah judul. */
@media (min-width:761px) and (max-height:1000px) {
  .app-content:has(> .rk-ringkasan) .fd-subjudul, .app-main:has(.rk-ringkasan) .app-footer { display:none; }
  .rk-ringkasan .rk-kendali { position:relative; padding:var(--sp-4) var(--sp-5); }
  .rk-ringkasan .rk-kendali-kepala { position:absolute; top:12px; right:18px; width:auto; min-height:0; } .rk-ringkasan .rk-kendali-kepala .rk-eyebrow { display:none; }
  .rk-ringkasan .rk-kendali-kepala + h2 { padding-right:132px; }
}
/* Satu layar: kotak angka sebaris (angka di kiri, nama di kanan) supaya kurva mendapat ruang. Makin pendek layarnya,
   makin banyak pelengkap yang mengalah; kurva selalu tinggal. */
@media (min-width:761px) {
  .rk-ringkasan .rk-sumber-kotak li { flex-direction:row; align-items:center; gap:var(--sp-2); padding:var(--sp-2) var(--sp-3); }
  .rk-ringkasan .rk-sumber-kotak b { font-size:var(--fs-20); } .rk-ringkasan .rk-sumber-kotak span { font-size:var(--fs-12); line-height:var(--lh-rapat); }
}
@media (min-width:761px) and (max-height:1000px) { .rk-ringkasan .rk-cara-baca { display:none; } }
@media (min-width:761px) and (max-height:800px) { .rk-ringkasan .rk-kendali { row-gap:var(--sp-2); } }
  @media (min-width:761px) and (max-width:1100px) { .rk-ringkasan .rk-legenda { grid-template-columns:minmax(0,1fr); } }
  @media (min-width:1100px) { html:has(.rk-ringkasan) { overflow:hidden; } } @media (min-width:761px) { .rk-ringkasan .rk-putus { align-items:center; } }
.rk-top { list-style:none; margin:0; padding:0; } .rk-top li { display:grid; grid-template-columns:22px minmax(0,1fr) auto 48px; align-items:start; gap:var(--sp-1) var(--sp-3); padding:var(--sp-2) 0; border-top:1px solid var(--c-bg); font-size:var(--fs-14); }
.rk-top li:first-child { border-top:0; } .rk-top-no { font-family:var(--font-angka); color:var(--c-ink-3); } .rk-top-nama { font-weight:var(--fw-judul); min-width:0; overflow-wrap:anywhere; } .rk-top .badge { white-space:nowrap; } .rk-top-nama small { display:block; font-weight:var(--fw-isi); font-size:var(--fs-12); color:var(--fd-muted,var(--c-ink-2)); }
.rk-top b { text-align:right; font-family:var(--font-angka); } .rk-top li i { grid-column:2 / -1; height:6px; border-radius:var(--r-pill); background:linear-gradient(90deg,var(--sen,var(--c-blue)) var(--w),var(--c-line-2) var(--w)); }
/* Halaman koreksi topik besar dan kasus: satu kartu, formulir sebaris di layar lebar, kasus berbaris dengan aksi di kanan. */
/* Dialog 10 topik teramai: judul selebar sisa baris, baris kedua sejajar judul, daftar kasus selebar baris. */
.rk-top-besar > li { grid-template-columns:20px minmax(0,1fr) auto; align-items:baseline; gap:0 var(--sp-3); padding:var(--sp-4) 0; }
.rk-top-besar > li:first-child { padding-top:var(--sp-1); } .rk-top-besar > li > .rk-top-nama { line-height:var(--lh-rapat); }
.rk-top-meta { grid-column:2 / -1; display:flex; flex-wrap:wrap; align-items:center; gap:var(--sp-1) var(--sp-3); margin-top:var(--sp-2); font-size:var(--fs-12); color:var(--fd-muted,var(--c-ink-2)); } .rk-top-meta .badge { white-space:nowrap; }
.rk-top-besar > li > i { grid-column:2 / -1; height:6px; margin-top:var(--sp-3); border-radius:var(--r-pill); background:linear-gradient(90deg,var(--c-blue) var(--w),var(--c-line-2) var(--w)); }
.rk-top .rk-top-kasus { grid-column:2 / -1; min-width:0; margin-top:var(--sp-3); font-weight:var(--fw-isi); } .rk-top-kasus summary { cursor:pointer; font-size:var(--fs-12); color:var(--fd-muted,var(--c-ink-2)); } .rk-top-kasus ul { list-style:none; margin:var(--sp-2) 0 0; padding:0; }
.rk-top .rk-top-kasus li { display:flex; flex-wrap:wrap; align-items:center; gap:2px var(--sp-3); padding:var(--sp-2) 0; border-top:1px solid var(--c-bg); font-size:var(--fs-13); } .rk-top-kasus li:first-child { border-top:0; } .rk-top-kasus li > :first-child { flex:1 1 60%; min-width:0; overflow-wrap:anywhere; } .rk-top-kc { display:inline-flex; align-items:center; gap:var(--sp-2); margin-left:auto; } .rk-top-kc em { font-style:normal; font-family:var(--font-angka); color:var(--fd-muted,var(--c-ink-2)); } .rk-top-kc .badge { white-space:nowrap; }
/* Ringkasan satu data di dialog Topik teramai: tombol kembali dan lanjut di atas, lalu isi dari /ringkasan/kasus. */
.rk-ks { display:flex; flex-direction:column; gap:14px; min-width:0; } .rk-ks-bilah { display:flex; flex-wrap:wrap; justify-content:space-between; gap:10px; }
.fd-btn.fd-btn-hijau { background:#15803D; color:#fff; border:1px solid #15803D; } .fd-btn.fd-btn-hijau:hover, .fd-btn.fd-btn-hijau:focus-visible { background:#166534; border-color:#166534; color:#fff; }
.rk-ks-fakta { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:10px 16px; margin:0; } .rk-ks-fakta dt { font-size:12px; color:var(--fd-muted,#64748B); } .rk-ks-fakta dd { margin:2px 0 0; font-size:14px; font-weight:600; overflow-wrap:anywhere; }
/* Keterangan di bawah judul alert turun baris, tidak dipotong. */
.rk-saw-isi small { white-space:normal; overflow:visible; } .rk-saw-isi b { -webkit-line-clamp:3; }
  /* tablet: kartu grafik lebar tetapi pendek, jadi grafik dibatasi lebarnya supaya tetap muat tanpa menggulir kartunya */
  @media (min-width:761px) and (max-width:1100px) { .rk-ringkasan .rk-kendali svg.gj { max-width:520px; align-self:center; } }
/* ===== Ringkasan: susunan dasbor (4 Des 2026) =====
   Strip angka di atas. Baris 1: tren topik | sebaran (peta). Baris 2: yang perlu didahulukan | sentimen per level | kuota
   (hanya Mabes). Dari lebar tablet ke atas HALAMAN tidak digulir; tiap kartu boleh digulir di dalamnya sendiri. */
.rk-kpi { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); padding:0; overflow:hidden; }
.rk-kpi-butir { min-width:0; display:flex; flex-direction:column; gap:var(--sp-1); padding:var(--sp-4) var(--sp-5); box-shadow:-1px -1px 0 var(--c-bg); }
.rk-kpi h2 { margin:0; font-family:inherit; font-size:var(--fs-13); font-weight:var(--fw-label); line-height:var(--lh-rapat); color:var(--fd-muted); }
.rk-kpi .rk-kepala { min-height:20px; } .rk-kpi .rk-nilai { min-height:34px; flex-wrap:wrap; gap:var(--sp-1) var(--sp-3); } .rk-kpi .rk-nilai b { font-family:inherit; font-size:var(--fs-28); font-weight:var(--fw-tebal); font-variant-numeric:tabular-nums; } .rk-kpi .rk-nilai b small { font-size:.48em; font-weight:var(--fw-judul); letter-spacing:0; } .fd .rk-kpi .rk-kecil a { color:var(--fd-muted); text-decoration:none; } .rk-kpi .rk-kecil a:hover { text-decoration:underline; }
.rk-cip { display:inline-flex; align-items:center; min-height:22px; padding:0 var(--sp-2); border-radius:var(--r-pill); background:var(--c-rendah-bg); color:var(--c-rendah-tx); font-size:var(--fs-12); font-weight:var(--fw-judul); white-space:nowrap; text-decoration:none; } .rk-nilai > .rk-cip { flex:none; } .rk-cip.is-merah { background:var(--c-kritis-bg); color:var(--c-kritis-tx); } .rk-cip.is-netral { background:var(--c-bg); color:var(--c-ink-2); }
.rk-ringkasan .rk-utama { grid-template-columns:minmax(0,1fr); }
/* Tren topik: kepala (judul dan pilihan topik), lalu daftar topik di kiri dan bidang grafik yang melar di kanan. */
.rk-tren { gap:var(--sp-3); }
.rk-tt-kepala { display:grid; grid-template-columns:auto auto minmax(0,1fr) minmax(140px,168px); grid-template-areas:"judul st alasan pilih"; align-items:center; gap:var(--sp-2) var(--sp-3); min-height:32px; }
.rk-tt-judul { grid-area:judul; min-width:0; }
/* Satu baris: judul, pil arah (Memanas / Mereda / Stabil), alasan (boleh terpotong elipsis), pilihan topik di kanan. */
@media (max-width:760px) { .rk-tt-kepala { grid-template-columns:auto minmax(0,1fr); grid-template-areas:"judul judul" "st alasan" "pilih pilih"; } }
.rk-tt-st { grid-area:st; justify-self:start; display:inline-flex; align-items:center; gap:var(--sp-1); min-height:24px; padding:0 var(--sp-3); border-radius:var(--r-pill); background:var(--c-bg); color:var(--c-ink-2); font-size:var(--fs-13); font-weight:var(--fw-tebal); line-height:var(--lh-angka); white-space:nowrap; }
.rk-tt-st::before { content:'→'; font-size:var(--fs-13); } .rk-tt-st.is-panas { background:var(--c-tinggi-bg); color:var(--c-tinggi-tx); } .rk-tt-st.is-panas::before { content:'↗'; } .rk-tt-st.is-reda { background:var(--c-rendah-bg); color:var(--c-rendah-tx); } .rk-tt-st.is-reda::before { content:'↘'; }
/* Boleh dua baris: di 1280 kolomnya sempit dan satu baris terpotong ("+11 postinga…"). */
.rk-tt-alasan { grid-area:alasan; min-width:0; overflow:hidden; display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:2; line-height:1.25; font-size:var(--fs-13); color:var(--fd-muted); }
.rk-tt-pilih { grid-area:pilih; height:36px; min-height:0; padding:0 var(--sp-3); border:1px solid var(--c-line-2); border-radius:var(--r-md); background:#fff; color:var(--c-ink); font:inherit; font-size:var(--fs-13); font-weight:var(--fw-judul); }
.rk-tt { flex:1 1 auto; min-width:0; min-height:0; display:flex; flex-direction:column; gap:var(--sp-3); }
.rk-tt-badan { flex:1 0 170px; min-height:170px; display:grid; grid-template-columns:minmax(150px,30%) minmax(0,1fr); grid-template-rows:minmax(0,1fr); gap:var(--sp-4); }
.rk-tt-topik { position:relative; list-style:none; min-height:0; margin:0; padding:0 var(--sp-1) 0 0; display:flex; flex-direction:column; gap:2px; overflow:hidden auto; overscroll-behavior:contain; scrollbar-width:thin; }
.rk-tt-topik { scroll-snap-type:y mandatory; } .rk-tt-topik > li { scroll-snap-align:start; } .rk-tt-topik.is-lanjut { -webkit-mask-image:linear-gradient(#000 calc(100% - 12px),transparent); mask-image:linear-gradient(#000 calc(100% - 12px),transparent); } /* tinggi daftar dipangkas JS ke kelipatan baris; pudar menandakan masih ada di bawah */
.rk-tt-baris { box-sizing:border-box; width:100%; display:grid; grid-template-columns:16px minmax(0,1fr) auto; gap:var(--sp-2); align-items:center; padding:var(--sp-1) var(--sp-2); border:0; border-radius:var(--r-md); background:none; color:var(--c-ink); font:inherit; text-align:left; cursor:pointer; }
.rk-tt-baris > .rk-lv-ikon { display:block; flex:none; }
.rk-tt-baris .rk-tt-n { font-size:var(--fs-13); font-weight:var(--fw-tebal); font-variant-numeric:tabular-nums; text-align:right; color:var(--c-ink); border-bottom:2px solid var(--w); }
.rk-tt-baris b { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; font-size:var(--fs-13); font-weight:var(--fw-judul); line-height:var(--lh-rapat); overflow-wrap:anywhere; }
.rk-tt-baris small { display:flex; flex-wrap:wrap; align-items:center; gap:2px var(--sp-2); margin-top:2px; font-size:var(--fs-12); line-height:var(--lh-rapat); color:var(--fd-muted); } .rk-tt-baris .badge { padding:1px var(--sp-2); font-size:var(--fs-12); line-height:var(--lh-isi); }
.rk-tt-baris:hover { background:var(--c-bg-2); } .rk-tt-baris.is-aktif { background:var(--c-blue-soft); } .rk-tt-baris:focus-visible { outline:2px solid var(--c-blue); outline-offset:-2px; }
.rk-tt-bidang { container-type:inline-size; min-width:0; display:grid; grid-template-columns:auto minmax(0,1fr); grid-template-rows:minmax(0,1fr) 16px; gap:var(--sp-2); padding:var(--sp-6) var(--sp-6) 0 0; }
.rk-tt-y, .rk-tt-x { position:relative; font-size:var(--fs-12); line-height:var(--lh-angka); color:var(--c-ink-2); font-variant-numeric:tabular-nums; }
.rk-tt-y span { position:absolute; right:0; transform:translateY(-50%); }
.rk-tt-x { grid-column:2; } .rk-tt-x span { position:absolute; top:2px; transform:translateX(-50%); white-space:nowrap; }
/* Bidang sempit: tanggal selang-seling dan "Hari ini" disembunyikan supaya tidak bertabrakan dengan "Besok". */
@container (max-width:380px) { .rk-tt-x span:nth-child(even):not(:last-child), .rk-tt-x span:nth-last-child(2) { display:none; } }
.rk-tt-plot { position:relative; min-width:0; } .rk-tt-plot svg { position:absolute; inset:0; width:100%; height:100%; overflow:visible; }
.rk-tt-zona { position:absolute; top:0; bottom:0; display:flex; align-items:center; justify-content:center; writing-mode:vertical-rl; transform:rotate(180deg); pointer-events:none; font-size:var(--fs-12); font-weight:var(--fw-label); letter-spacing:.06em; color:var(--c-blue); white-space:nowrap; overflow:hidden; }
.rk-tt-hariini { stroke:var(--c-ink-3); stroke-width:1; stroke-dasharray:4 4; }
/* Perkiraan besok: sambungan putus-putus ke slot Besok dengan warna topiknya; angka "~N" hanya untuk topik terpilih atau disorot. */
.rk-tt-ramal { position:absolute; display:none; transform:translate(calc(-100% - 6px), calc(-100% - 8px)); padding:1px var(--sp-2); border-radius:var(--r-xs); background:#fff; color:var(--w); font-size:var(--fs-12); font-weight:var(--fw-tebal); line-height:var(--lh-isi); box-shadow:var(--sh-0); pointer-events:none; white-space:nowrap; }
.rk-tt-ramal.is-bawah { transform:translate(calc(-100% - 6px), 8px); } .rk-tt-ramal.is-aktif, .rk-tt-ramal.is-sorot { display:block; }
.rk-tt-grid { stroke:var(--c-line); stroke-width:1; stroke-dasharray:4 5; } .rk-tt-grid.is-dasar { stroke:var(--c-line); stroke-dasharray:none; }
.rk-tt-garis { fill:none; stroke:var(--w); stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
.rk-tt-g.is-putus .rk-tt-garis { stroke-dasharray:7 5; }
.rk-tt-area { display:none; } .rk-tt-g.is-aktif .rk-tt-area { display:inline; }
/* Satu topik dipilih: kurva lain memudar jadi latar; menyorot nama topik di daftar menebalkan kurvanya. */
.rk-tt.is-satu .rk-tt-garis { stroke:var(--c-line); stroke-width:1.5; }
.rk-tt:has(.rk-tt-g.is-sorot) .rk-tt-g:not(.is-sorot) .rk-tt-garis { opacity:.3; }
.rk-tt.is-satu .rk-tt-g.is-aktif .rk-tt-garis, .rk-tt .rk-tt-g.is-sorot .rk-tt-garis { stroke:var(--w); stroke-width:3; opacity:1; }
.rk-tt-puncak { box-sizing:border-box; position:absolute; width:12px; height:12px; margin:calc(var(--sp-2) * -1) 0 0 calc(var(--sp-2) * -1); border:3px solid var(--w); border-radius:50%; background:var(--l, #fff); box-shadow:var(--sh-0); pointer-events:none; }
.rk-tt-titik { box-sizing:border-box; position:absolute; width:10px; height:10px; margin:calc(var(--sp-1) * -1) 0 0 calc(var(--sp-1) * -1); border:2px solid #fff; border-radius:50%; background:var(--l); box-shadow:0 0 0 1px rgba(15,23,42,.18); pointer-events:none; }
.rk-tt-puncak b { position:absolute; left:50%; bottom:11px; transform:translateX(-50%); padding:1px var(--sp-2); border-radius:var(--r-xs); background:var(--c-navy); color:#fff; font-size:var(--fs-12); font-weight:var(--fw-judul); line-height:var(--lh-isi); white-space:nowrap; }
.rk-tt-pandu { position:absolute; top:0; bottom:0; width:0; border-left:1px dashed var(--c-ink-3); pointer-events:none; }
.rk-tt-tip { position:absolute; top:4px; z-index:2; width:max-content; min-width:150px; max-width:300px; margin-left:var(--sp-3); padding:var(--sp-3) var(--sp-3); border-radius:var(--r-md); background:var(--c-navy); color:#fff; box-shadow:0 10px 24px rgba(11,31,77,.28); font-size:var(--fs-13); line-height:var(--lh-rapat); pointer-events:none; }
.rk-tt-tip.is-kiri { margin-left:calc(var(--sp-3) * -1); transform:translateX(-100%); }
.rk-tt-tip strong { display:block; font-weight:var(--fw-judul); } .rk-tt-tip small { display:block; margin-top:var(--sp-2); font-size:var(--fs-12); color:var(--c-line); }
.rk-tt-tip p { display:grid; grid-template-columns:8px minmax(0,1fr) auto; align-items:center; gap:var(--sp-2); margin:var(--sp-1) 0 0; }
.rk-tt-tip p i { width:8px; height:8px; border-radius:50%; } .rk-tt-tip p span { overflow-wrap:anywhere; color:var(--c-line); } .rk-tt-tip p b { font-family:var(--font-angka); }
.rk-tt-titik[hidden], .rk-tt-puncak[hidden], .rk-tt-pandu[hidden], .rk-tt-tip[hidden], .rk-tt-rinci[hidden] { display:none; }
.rk-tt-rinci { flex:none; display:flex; flex-direction:column; gap:var(--sp-2); min-width:0; }
.rk-tt-h3 { margin:0; font-size:var(--fs-13); font-weight:var(--fw-tebal); color:var(--c-ink); } .rk-tt-alert { margin:0; font-size:var(--fs-13); color:var(--c-ink-2); }
/* Kolom platform selebar lencana terpanjang di daftar (subgrid), supaya awal teks tiap berita lurus. */
.rk-tt-daftar { list-style:none; margin:0; padding:0; display:grid; grid-template-columns:auto minmax(0,1fr) auto; column-gap:var(--sp-3); } .rk-tt-daftar li { grid-column:1 / -1; display:grid; grid-template-columns:subgrid; align-items:center; padding:var(--sp-2) 0; border-top:1px solid var(--c-bg); font-size:var(--fs-13); } .rk-tt-daftar .rk-tt-plat { justify-self:start; }
.rk-tt-daftar li:first-child { border-top:0; }
.rk-tt-plat { padding:2px var(--sp-2); border-radius:var(--r-pill); background:var(--c-bg); color:var(--c-ink-2); font-size:var(--fs-12); font-weight:var(--fw-judul); text-transform:uppercase; }
.rk-tt-teks { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; overflow-wrap:anywhere; }
.rk-tt-daftar a { font-weight:var(--fw-judul); color:var(--c-blue); text-decoration:none; } .rk-tt-daftar a:hover { text-decoration:underline; }
.rk-tt-kosong { margin:0; font-size:var(--fs-13); color:var(--c-ink-3); }
/* Kuota: cincin persentase, angka aslinya di sebelah cincin. */
#rk-rinci .pc-card > ul { margin:0; padding-left:var(--sp-5); font-size:var(--fs-14); line-height:var(--lh-isi); color:var(--fd-ink); } #rk-rinci .pc-card > ul.rk-ubah { padding-left:0; }
.rk-krs { flex:1 1 auto; min-height:108px; container-type:size; display:flex; flex-direction:column; gap:var(--sp-3); }
@media (min-width:761px) {
  .app-content:has(> .rk-ringkasan) .fd-subjudul, .app-main:has(.rk-ringkasan) .app-footer { display:none; }
  .rk-kpi { grid-template-columns:none; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr); }
  .rk-ringkasan .rk-utama { flex:1 1 0; min-height:0; grid-template-columns:minmax(0,1fr); grid-template-rows:none; grid-auto-rows:auto; }
  .rk-ringkasan .rk-utama > * { min-height:0; }
  .rk-ringkasan .rk-kartu { overflow:hidden auto; overscroll-behavior:contain; scrollbar-width:thin; }
  /* Kartu grafik tidak memotong tooltip tren topik: tooltip boleh menutupi kartu di bawahnya. */
  .rk-ringkasan #rk-grafik { overflow:visible; position:relative; z-index:3; }
  /* Satu topik dipilih: daftar berita muncul di bawah grafik; kartu menggulir di dalam bingkainya, tidak meluber menimpa kartu di bawahnya. */
  .rk-ringkasan #rk-grafik:has(.rk-tt-rinci:not([hidden])) { overflow:hidden auto; }
  .rk-tt:has(> .rk-tt-rinci:not([hidden])) { min-height:auto; }
  /* Desktop (>=1100px): dua kolom. Kiri lebar: tren topik lalu sebaran (tepi kiri-kanan sama). Kanan sempit: level lalu kredit/status. Di bawah itu bertumpuk: tren, sebaran, level, kredit. */
}
/* Tablet: grafik selebar halaman; peta dan daftar di tengah; level dan kuota di baris pendek paling bawah. */
@media (min-width:761px) and (max-width:1100px) {
  /* kartu bertumpuk setinggi isinya; halaman yang digulir biasa */
  .rk-ringkasan .rk-utama { grid-template-rows:minmax(340px,auto) minmax(300px,auto) minmax(220px,auto) minmax(220px,auto); }
  .rk-kpi-butir { padding:var(--sp-3) var(--sp-4); }
}
/* Ponsel: halaman bertumpuk dan digulir biasa; daftar topik di atas bidang grafiknya. */
@media (max-width:760px) {
  .rk-tt-badan { flex:none; min-height:0; grid-template-columns:minmax(0,1fr); grid-template-rows:auto 200px; } .rk-tt-topik { max-height:156px; }
  .rk-kpi-butir { padding:var(--sp-3) var(--sp-4); }
}
/* Ponsel dan tablet: kartu angka sempit, tombol kepala dan angkanya dikecilkan supaya tidak turun baris. */
@media (max-width:1100px) {
  .rk-kpi .rk-kepala > :not(h2) { font-size:var(--fs-13); } .rk-kpi .rk-nilai b { font-size:var(--fs-28); }
}
/* Ponsel: tabel bertumpuk (pantau-c.css); baris Nilai akhir tanpa sel kosong, nilainya di kanan. */
@media (max-width:760px) {
  #rk-rinci .pc-tabel tfoot td:empty { display:none; } #rk-rinci .pc-tabel tfoot td.num { margin-left:auto; }
}
/* Layar pendek (laptop 1366 x 768 dengan bilah peramban): jarak dan angka sedikit dirapatkan supaya grafik tetap lega. */
@media (min-width:761px) and (max-height:760px) {
  .rk-ringkasan { gap:var(--sp-3); } .rk-ringkasan .rk-utama { gap:var(--sp-3); } .rk-ringkasan .rk-kartu { gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); }
  .rk-kpi-butir { gap:2px; padding:var(--sp-3) var(--sp-4); } .rk-kpi .rk-nilai { min-height:26px; } .rk-kpi .rk-nilai b { font-size:var(--fs-28); }
  .rk-tt-badan { flex-basis:140px; min-height:140px; } .rk-tt-bidang { padding-top:var(--sp-5); }
}
/* Grafik jejak di Ringkasan: teks di kiri, grafik di kanan setinggi kartu (seperti kartu tren topik), tidak terpotong. */
@media (min-width:761px) {
  .rk-ringkasan .rk-kendali:has(> svg.gj) { display:grid; grid-template-columns:minmax(200px,5fr) minmax(0,8fr); grid-template-rows:max-content max-content max-content minmax(0,1fr) auto auto; gap:var(--sp-2) var(--sp-5); }
  .rk-ringkasan .rk-kendali:has(> svg.gj) > * { grid-column:1; }
  .rk-ringkasan .rk-kendali:has(> svg.gj) > .rk-kendali-kepala { position:static; grid-row:1; justify-content:flex-start; } .rk-ringkasan .rk-kendali:has(> svg.gj) .rk-eyebrow { display:none; }
  .rk-ringkasan .rk-kendali:has(> svg.gj) > h2 { grid-row:2; padding-right:0; -webkit-line-clamp:3; }
  .rk-ringkasan .rk-kendali:has(> svg.gj) > .rk-putus { grid-row:3; }
  /* keterangan bawah selebar kartu: kolom teks kiri tidak sesak dan grafik dapat tinggi penuh */
  .rk-ringkasan .rk-kendali:has(> svg.gj) > .rk-kaki { grid-column:1 / -1; grid-row:6; }
  /* !important: mengalahkan height:auto !important milik aturan .rk-kendali svg.gj di atas */
  .rk-ringkasan .rk-kendali:has(> svg.gj) > svg.gj { grid-column:2; grid-row:1 / 5; width:100%; height:100% !important; min-height:150px; max-width:none; align-self:stretch; }
  .rk-ringkasan .rk-kendali:has(> svg.gj) > .gj-legenda { grid-column:1 / -1; grid-row:5; margin:0; }
}
/* Saat grafik jejak tampil, baris atas diberi tinggi lebih supaya grafiknya lega. */
  .rk-lainnya { display:flex; align-items:center; justify-content:center; gap:var(--sp-2); width:100%; min-height:48px; margin-top:var(--sp-4); padding:0 var(--sp-4); border:1px solid var(--c-line); border-radius:var(--r-md); background:var(--c-blue-soft); color:var(--fd-blue); font:inherit; font-size:var(--fs-16); font-weight:var(--fw-judul); cursor:pointer; }
.rk-lainnya svg { transition:transform var(--t-cepat); } .rk-lainnya[aria-expanded=true] svg { transform:rotate(180deg); }
.rk-lv-tumpuk { display:flex; gap:2px; height:18px; border-radius:var(--r-pill); overflow:hidden; background:var(--c-bg); } .rk-lv-tumpuk i { display:block; min-width:4px; }
.rk-lv-daftar { display:grid; gap:var(--sp-1); margin-top:var(--sp-2); }
.rk-lv-baris { display:grid; grid-template-columns:22px minmax(110px,170px) minmax(0,1fr) 86px; align-items:center; gap:var(--sp-3); padding:var(--sp-2) var(--sp-2); border-radius:var(--r-md); color:inherit; text-decoration:none; } a.rk-lv-baris:hover { background:var(--c-bg); }
.fd a.rk-lv-baris, .rk-lv-baris { color:var(--c-ink); } /* baris tautan tetap berwarna tinta, bukan biru tautan */
.rk-lv-ik { display:flex; } .rk-lv-nama { font-size:var(--fs-16); font-weight:var(--fw-judul); min-width:0; }
.rk-lv-bar { height:14px; border-radius:var(--r-pill); background:var(--c-bg); overflow:hidden; } .rk-lv-bar i { display:block; height:100%; border-radius:var(--r-pill); }
.rk-lv-n { display:flex; align-items:baseline; justify-content:flex-end; gap:var(--sp-2); } .rk-lv-n b { font-size:var(--fs-20); font-weight:var(--fw-tebal); font-variant-numeric:tabular-nums; } .rk-lv-n small { font-size:var(--fs-12); color:var(--fd-muted); }
@media (max-width:480px) { .rk-lv-baris { grid-template-columns:22px minmax(0,1fr) auto; } .rk-lv-bar { grid-column:1 / -1; grid-row:2; } }
#rk-alert-rinci .rk-lv-nama { font-size:var(--fs-14); } #rk-alert-rinci .rk-lv-n b { font-size:var(--fs-14); font-weight:var(--fw-judul); }
.rk-mn { display:grid; gap:var(--sp-4); margin-top:var(--sp-2); } .rk-mn-kepala { display:flex; flex-wrap:wrap; align-items:center; gap:var(--sp-1) var(--sp-3); }
.rk-mn-label { display:inline-block; padding:var(--sp-1) var(--sp-4); border-radius:var(--r-pill); background:var(--c-blue-soft); color:var(--fd-blue); font-size:var(--fs-14); font-weight:var(--fw-judul); text-decoration:none; } a.rk-mn-label:hover { background:var(--c-blue-soft); }
.rk-mn-kepala small { font-size:var(--fs-12); color:var(--fd-muted); }
/* Kolom pil lebar tetap supaya tanda dan teks sejajar di semua baris; pil, tanda, dan baris pertama teks setinggi 21px (14px × 1,5). Jarak antarbaris 12px (9 Des 2026). */
.rk-mn-daftar { list-style:none; margin:var(--sp-2) 0 0; padding:0; display:grid; gap:var(--sp-3); } .rk-mn-daftar li { display:grid; grid-template-columns:84px 136px minmax(0,1fr) auto; align-items:start; gap:var(--sp-3); line-height:var(--lh-isi); }
.rk-mn-pf { justify-self:start; max-width:100%; box-sizing:border-box; padding:2px var(--sp-2); border-radius:var(--r-pill); background:var(--c-bg); color:var(--c-ink-2); font-size:var(--fs-12); line-height:17px; font-weight:var(--fw-label); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
/* Tanda sentimen dan level: bentuk pil sama dengan pil platform, warnanya dari kelas badge-* (tokens.css). Kolom 136px muat "Negatif" + "Sedang". */
.rk-mn-tanda { display:flex; flex-wrap:wrap; gap:var(--sp-1); min-width:0; } .rk-mn-tanda b { padding:2px var(--sp-2); border-radius:var(--r-pill); font-size:var(--fs-12); line-height:17px; font-weight:var(--fw-label); white-space:nowrap; }
.rk-mn-daftar .pc-tautan { line-height:21px; }
@media (max-width:760px) { .rk-mn-daftar li { grid-template-columns:auto minmax(0,1fr) auto; row-gap:var(--sp-1); } .rk-mn-pf { grid-area:1/1; } .rk-mn-tanda { grid-area:1/2; } .rk-mn-daftar .pc-tautan { grid-area:1/3; } .rk-mn-teks { grid-area:2/1/3/4; } }
.rk-mn-teks { font-size:var(--fs-14); min-width:0; overflow-wrap:anywhere; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.rk-alert-sub { margin:var(--sp-4) 0 var(--sp-2); font-size:var(--fs-14); font-weight:var(--fw-judul); }
/* ===== Ringkasan: gaya kartu bersih (khusus .rk-ringkasan; /keputusan memakai partial ini juga dan tidak berubah). =====
   Blok ini sengaja di akhir dan memakai .rk-ringkasan di depan supaya menang atas aturan responsif di atas. */
.app-content:has(> .rk-ringkasan) { background:var(--c-bg-2); }
.rk-ringkasan { gap:var(--sp-4); } .rk-ringkasan .rk-utama { gap:var(--sp-4); }
.rk-ringkasan .fd-card { background:#fff; border:0; border-radius:var(--r-lg); box-shadow:var(--sh-1); }
.rk-ringkasan .rk-kartu { padding:var(--sp-5) var(--sp-5); gap:var(--sp-3); }
.rk-ringkasan .rk-kartu h2 { font-size:var(--fs-16); font-weight:var(--fw-judul); color:var(--c-ink); }
.rk-ringkasan .rk-kartu h2 small { font-size:var(--fs-13); font-weight:var(--fw-label); color:var(--c-ink-2); }
.rk-ringkasan .rk-teks, .fd .rk-ringkasan a.rk-teks { font-size:var(--fs-13); font-weight:var(--fw-label); color:var(--c-blue-hover); text-decoration:none; } .rk-ringkasan .rk-teks:hover { color:var(--c-blue-hover); text-decoration:underline; }
.rk-ringkasan .rk-kecil, .rk-ringkasan .rk-legenda, .rk-ringkasan .rk-saw-isi small { color:var(--c-ink-2); }
/* Strip angka: empat kartu terpisah */
.rk-ringkasan .rk-kpi { gap:var(--sp-4); padding:0; background:none; border:0; border-radius:0; box-shadow:none; overflow:visible; }
.rk-ringkasan .rk-kpi-butir { gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); background:#fff; border-radius:var(--r-lg); box-shadow:var(--sh-1); }
.rk-ringkasan .rk-kpi .rk-kepala { flex-wrap:wrap; justify-content:flex-start; gap:2px var(--sp-2); min-height:26px; } /* wrap: "Tiket" lebih panjang dari "Tiket", tautan turun ke baris kedua bila kartu sempit */
.rk-ringkasan .rk-kpi .rk-kepala > .rk-teks, .rk-ringkasan .rk-kpi .rk-kepala > a { margin-left:auto; flex:none; white-space:nowrap; }
.rk-ringkasan .rk-ikon { flex:none; display:grid; place-items:center; width:26px; height:26px; border-radius:var(--r-sm); background:var(--c-bg); color:var(--c-ink); }
.rk-ringkasan .rk-kpi h2 { min-width:0; font-size:var(--fs-14); font-weight:var(--fw-label); line-height:var(--lh-rapat); color:var(--c-ink); }
.rk-ringkasan .rk-kpi .rk-nilai { flex-wrap:nowrap; align-items:center; gap:var(--sp-2); min-height:0; padding:var(--sp-2) var(--sp-3); border-radius:var(--r-md); background:var(--c-bg-2); }
.rk-ringkasan .rk-kpi .rk-nilai b { font-size:var(--fs-28); font-weight:var(--fw-tebal); font-variant-numeric:tabular-nums; }
.rk-ringkasan .rk-kpi .rk-nilai > .rk-cip { margin-left:auto; }
.rk-ringkasan .rk-cip { min-height:0; padding:var(--sp-1) var(--sp-3); border:0; border-radius:var(--r-pill); background:var(--c-bg); color:var(--c-ink); font-size:var(--fs-12); font-weight:var(--fw-judul); }
.rk-ringkasan .rk-cip.is-merah { background:var(--c-kritis-bg); color:var(--c-kritis-tx); } .rk-ringkasan .rk-cip.is-netral { background:var(--c-bg); color:var(--c-ink); }
.rk-ringkasan .rk-kpi .rk-kecil { font-size:var(--fs-12); font-weight:var(--fw-label); line-height:var(--lh-rapat); color:var(--c-ink-2); white-space:normal; overflow:visible; text-overflow:clip; }
.fd .rk-ringkasan .rk-kpi .rk-kecil a { color:var(--c-ink-2); }
/* Sebaran */
.rk-ringkasan .rk-bars { font-size:var(--fs-14); padding:var(--sp-1) 0; } .rk-ringkasan .rk-bars .fd-n, .rk-ringkasan .rk-bars b { text-align:right; font-variant-numeric:tabular-nums; }
.rk-ringkasan .rk-bars .fd-meter { height:6px; border-radius:var(--r-pill); background:var(--c-bg); overflow:hidden; } .rk-ringkasan .rk-bars .fd-meter > i { height:100%; border-radius:var(--r-pill); background:var(--c-blue-hover); }
.rk-ringkasan .rk-pilih { height:32px; padding:var(--sp-1); background:var(--c-bg); border:0; align-items:center; } .rk-ringkasan .rk-pilih span { padding:var(--sp-1) var(--sp-3); font-size:var(--fs-13); font-weight:var(--fw-label); color:var(--c-ink-2); }
.rk-ringkasan .rk-pilih input:checked + span { background:#fff; color:var(--c-ink); box-shadow:var(--sh-0); }
/* Donat, legenda, kuota */
/* Tren topik: garis lebih tenang bila belum ada yang disorot */
.rk-ringkasan .rk-tt-garis { stroke-opacity:.55; }
.rk-ringkasan .rk-tt.is-satu .rk-tt-g.is-aktif .rk-tt-garis, .rk-ringkasan .rk-tt .rk-tt-g.is-sorot .rk-tt-garis { stroke-opacity:1; }
.rk-ringkasan .rk-tt-grid { stroke:var(--c-line-2); } .rk-ringkasan .rk-tt-grid.is-dasar { stroke:var(--c-line); }
/* Kartu tren di layar lebar (zoom besar, layar pendek):
   - tanpa topik dipilih: isi ikut menyusut, tetapi bidang grafik minimal 150px supaya angka sumbu dan tanggal tidak bertumpuk;
   - topik dipilih: grafik tetap 190px di atas, daftar berita di bawahnya, kartunya yang digulir;
   - baris grafik minimal 290px; bila layar terlalu pendek bidang kartu di bawahnya ikut digulir, bukan isi grafik yang bocor ke kartu lain. */
/* Responsif: menyusul aturan di atas yang kalah spesifik */
@media (max-width:1100px) { .rk-ringkasan .rk-kpi .rk-nilai b { font-size:var(--fs-20); } }
@media (max-width:760px) { .rk-ringkasan .rk-kpi { gap:var(--sp-3); } .rk-ringkasan .rk-kpi-butir { padding:var(--sp-3) var(--sp-4); } .rk-ringkasan .rk-kpi .rk-kepala { flex-wrap:nowrap; gap:2px var(--sp-2); } .rk-ringkasan .rk-kpi .rk-kepala > h2 { flex:1 1 auto; min-width:0; } .rk-ringkasan .rk-kpi .rk-kepala > .rk-teks, .rk-ringkasan .rk-kpi .rk-kepala > a { margin-left:0; } }
@media (min-width:761px) and (max-height:1000px) { .rk-ringkasan .rk-kpi-butir { gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); } .rk-ringkasan .rk-kpi .rk-nilai { padding:var(--sp-2) var(--sp-3); } }
@media (min-width:761px) and (max-height:760px) {
  .rk-ringkasan, .rk-ringkasan .rk-utama, .rk-ringkasan .rk-kpi { gap:var(--sp-3); }
  .rk-ringkasan .rk-kartu { gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); }
  .rk-ringkasan .rk-kpi-butir { gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); }
  .rk-ringkasan .rk-ikon { width:24px; height:24px; } .rk-ringkasan .rk-kpi .rk-kepala { min-height:24px; }
  .rk-ringkasan .rk-kpi .rk-nilai { padding:var(--sp-1) var(--sp-3); } .rk-ringkasan .rk-kpi .rk-nilai b { font-size:var(--fs-20); }
}
/* Statistik sentimen: bar tiga warna di kartu KPI, filter periode dan daftar di dialog. */
.rk-nilai .rk-sen-bar { display:flex; height:8px; min-width:60px; border-radius:var(--r-pill); overflow:hidden; background:var(--c-line-2); }
/* Kartu sempit (ponsel, tablet): bilah turun ke bawah angka selebar kotak, bukan keluar garis kartu. */
@media (max-width:760px) { .rk-ringkasan .rk-kpi .rk-nilai { flex-wrap:wrap; row-gap:var(--sp-1); } .rk-ringkasan .rk-kpi .rk-nilai b { flex:0 1 auto; min-width:0; } .rk-ringkasan .rk-kpi .rk-nilai > .rk-cip { margin-left:0; } } /* HP: isi kartu turun baris, tidak keluar dari kartu */
.rk-ringkasan .rk-kpi .rk-nilai:has(> .rk-sen-bar) { flex-wrap:wrap; row-gap:var(--sp-2); } .rk-ringkasan .rk-kpi .rk-nilai > .rk-sen-bar { flex:1 1 60px; }
.rk-sen-bar i { display:block; height:100%; margin:0; border-radius:0; } .rk-sen-bar .is-hijau { background:var(--c-rendah); } .rk-sen-bar .is-abu { background:var(--c-ink-3); } .rk-sen-bar .is-merah { background:var(--c-kritis); }
[data-rk-sentimen-isi][aria-busy="true"] { opacity:.55; transition:opacity var(--t-cepat); }
[data-rk-sentimen-isi] .rk-bars { grid-template-columns:minmax(0,38%) minmax(0,1fr) 88px; } /* kolom angka tetap, supaya batang semua baris sama panjang */
/* Donat sentimen di dialog: donat kiri, legenda kanan (ponsel: ditumpuk). */
.rk-sen-donat-isi { display:flex; align-items:center; gap:var(--sp-5) var(--sp-7); flex-wrap:wrap; padding:var(--sp-2) 0 var(--sp-3); }
.rk-sen-don { position:relative; flex:none; width:170px; aspect-ratio:1; } .rk-sen-don svg { display:block; width:100%; height:100%; }
.rk-sen-don p { position:absolute; inset:0; margin:0; padding:0 22%; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:var(--sp-1); text-align:center; pointer-events:none; }
.rk-sen-don p b { font-size:var(--fs-28); font-weight:var(--fw-tebal); line-height:var(--lh-angka); letter-spacing:-.02em; font-variant-numeric:tabular-nums; color:var(--c-kritis-tx); } .rk-sen-don p span { font-size:var(--fs-12); line-height:var(--lh-rapat); color:var(--c-ink-2); } .rk-sen-don p small { font-size:var(--fs-12); line-height:var(--lh-rapat); color:var(--fd-muted); }
.rk-sen-irisan { cursor:pointer; outline:none; } .rk-sen-irisan circle { transition:stroke-width var(--t-cepat); } .rk-sen-irisan:hover circle, .rk-sen-irisan.is-sorot circle { stroke-width:6.5; }
.rk-sen-leg { flex:1 1 280px; min-width:0; margin:0; padding:0; list-style:none; display:grid; gap:var(--sp-1); }
.rk-sen-leg li { display:grid; grid-template-columns:22px minmax(0,1fr) auto; align-items:center; gap:2px var(--sp-3); padding:var(--sp-2) var(--sp-3); border-radius:var(--r-md); outline:none; } .rk-sen-leg li:focus-visible { outline:2px solid var(--fd-blue); outline-offset:1px; }
.rk-sen-leg li.is-sorot { background:var(--c-bg); } .rk-sen-leg li[data-k=netral] .rk-sen-ikon { stroke:var(--c-ink-2); }
.rk-sen-leg .nm { font-weight:var(--fw-judul); } .rk-sen-leg .num { font-variant-numeric:tabular-nums; } .rk-sen-leg .num small { font-weight:var(--fw-label); color:var(--fd-muted); }
.rk-sen-leg .cip { grid-column:2 / -1; display:flex; flex-wrap:wrap; gap:var(--sp-2); } .rk-sen-leg .cip span { padding:2px var(--sp-2); border-radius:var(--r-pill); background:var(--c-bg); font-size:var(--fs-12); color:var(--c-ink-2); }
.rk-sen-leg p { grid-column:2 / -1; margin:0; font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--fd-muted); }
/* Baris yang bisa diklik (ada isinya): panah di kanan angka, berputar saat daftar postingannya terbuka di bawah donat. */
.rk-sen-leg li[data-url] { cursor:pointer; } .rk-sen-leg li[data-url]:hover { background:#F3F6FC; } .rk-sen-leg button.nm { justify-self:start; padding:0; border:0; background:none; font:inherit; font-weight:700; color:inherit; cursor:pointer; text-align:left; }
.rk-sen-leg .num svg { margin-left:6px; vertical-align:-3px; color:var(--fd-muted); transition:transform .15s; } .rk-sen-leg li.is-buka .num svg { transform:rotate(180deg); }
.rk-sen-daftar { max-height:320px; overflow:auto; margin:0 0 10px; padding:0 12px 6px; border:1px solid #E8EDF5; border-radius:12px; font-size:13px; color:var(--fd-muted); } .rk-sen-daftar[hidden] { display:none; } .rk-sen-daftar .rk-tt-teks { color:#0B1220; }
.rk-sen-daftar .rk-alert-sub { position:sticky; top:0; margin:0; padding:10px 0 6px; background:#fff; color:#0B1220; } .rk-sen-taut { display:flex; justify-content:flex-end; gap:12px; white-space:nowrap; }
/* Layar sempit: dua tautan menghabiskan lebar, jadi teks postingan turun ke baris sendiri di bawah platform dan tautan. */
@media (max-width:700px) { .rk-sen-daftar .rk-tt-plat { white-space:nowrap; } .rk-sen-daftar .rk-sen-taut { grid-column:3; } .rk-sen-daftar .rk-tt-teks { grid-column:1 / -1; order:1; margin-top:4px; } }
/* Baris level negatif yang ada isinya: tombol tanpa chrome, panah berputar saat daftarnya terbuka tepat di bawah baris. */
.rk-bars-buka { cursor:pointer; } .rk-bars-buka:hover { background:#F3F6FC; } .rk-bars-buka button { justify-self:start; display:inline-flex; align-items:center; gap:6px; padding:0; border:0; background:none; font:inherit; color:inherit; cursor:pointer; text-align:left; border-radius:var(--r-sm,4px); } .rk-bars-buka button:focus-visible { outline:2px solid var(--fd-blue); outline-offset:2px; }
.rk-bars-buka button svg { flex:none; color:var(--fd-muted); transition:transform .15s; } .rk-bars-buka.is-buka button svg { transform:rotate(180deg); }
@media (prefers-reduced-motion:reduce) { .rk-sen-leg .num svg, .rk-bars-buka button svg { transition:none; } }
#rk-rinci .rk-sen-leg .nm, #rk-rinci .rk-sen-leg .num { font-size:var(--fs-14); } #rk-rinci .rk-sen-leg .num small { font-size:var(--fs-12); } /* seragam dengan baris rincian lain */
.rk-sen-topik { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:var(--sp-4); } .rk-sen-topik > div { min-width:0; } .rk-sen-topik h4 { margin:0 0 var(--sp-1); font-size:var(--fs-14); }
.rk-sen-pf { margin:var(--sp-3) 0 var(--sp-2); flex-wrap:wrap; } .fd .rk-sen-pf.fd-pills { flex-wrap:wrap; overflow:visible; } /* di ponsel pil platform turun baris, bukan strip gulir: semua pilihan terlihat */
.rk-sen-aksi { display:flex; align-items:center; flex-wrap:nowrap; justify-content:flex-end; gap:var(--sp-1) var(--sp-3); } .rk-sen-aksi small { color:var(--fd-muted); font-size:var(--fs-12); white-space:nowrap; }
.rk-lipat > summary:focus-visible { outline:2px solid var(--fd-blue); outline-offset:2px; }
.rk-lipat { border-top:1px solid var(--fd-line,var(--c-line)); margin-top:var(--sp-3); } .rk-lipat > summary { display:flex; align-items:center; gap:var(--sp-3); min-height:40px; cursor:pointer; list-style:none; } .rk-lipat > summary::-webkit-details-marker { display:none; }
.rk-lipat > summary .rk-alert-sub { margin:0; flex:1 1 auto; } .rk-lipat-ring { font-size:var(--fs-13); color:var(--fd-muted); white-space:nowrap; flex:none; } .rk-lipat-panah { flex:none; transition:transform var(--t-cepat); } .rk-lipat[open] > summary .rk-lipat-panah { transform:rotate(180deg); }
.rk-lipat-kecil > summary { font-size:var(--fs-13); font-weight:var(--fw-label); color:var(--fd-muted); } .rk-lipat-kecil > summary span { flex:1 1 auto; } .rk-lipat-kecil { border-top:0; margin-top:0; }
@media (prefers-reduced-motion:reduce) { .rk-lipat-panah { transition:none; } }
@media (max-width:1100px) { .rk-sen-topik { grid-template-columns:minmax(0,1fr); } }
/* Di ponsel empat pilihan periode harus muat selebar dialog; bila tetap tidak muat, turun ke baris berikutnya, tidak terpotong. */
@media (max-width:760px) { .rk-sen-aksi { justify-content:flex-start; margin-top:var(--sp-2); width:100%; } .rk-sen-aksi small { flex:1 1 0; min-width:0; white-space:normal; text-align:right; } .rk-sen-donat-isi { justify-content:center; } }
/* ===== Ringkasan: kartu angka, prioritas, level, dan kredit bergaya baru (khusus .rk-ringkasan) ===== */
/* Kepala kartu (bukan kartu angka) boleh turun ke baris kedua, tidak meluber. */
.rk-ringkasan .rk-kartu .rk-kepala { flex-wrap:wrap; gap:var(--sp-2) var(--sp-3); } .rk-ringkasan .rk-kartu .rk-kepala > h2 { min-width:0; }
/* Kartu angka: ikon + judul (+ pil di kanan), angka besar + gambar mini, satu baris legenda. */
.rk-ringkasan .rk-kpi { gap:var(--sp-4); }
.rk-ringkasan .rk-kpi-butir { container-type:inline-size; justify-content:space-between; gap:var(--sp-3); padding:var(--sp-4) var(--sp-4); } /* sisa tinggi (kartu disamakan tingginya) dibagi rata di antara baris, tidak menumpuk di bawah */
.rk-ringkasan .rk-kpi-butir:not(:has(> .rk-lg)) > .rk-kpi-ket { margin-top:auto; } /* kartu tanpa legenda (Topik): angka tetap sejajar kartu lain, sisa tinggi di atas keterangan periode */
.rk-ringkasan .rk-kpi .rk-kepala { flex-wrap:nowrap; align-items:center; justify-content:flex-start; gap:var(--sp-1) var(--sp-3); min-height:30px; }
.rk-ringkasan .rk-kpi .rk-kepala > .rk-cip-kanan { margin-left:auto; flex:none; white-space:nowrap; } /* pil tetap sebaris dengan judul; judul yang mengalah */
.rk-ringkasan .rk-kpi .rk-kepala > h2 > button { max-width:100%; overflow:hidden; white-space:nowrap; }
.rk-ringkasan .rk-kpi .rk-kepala > h2 { flex:0 1 auto; min-width:0; margin:0; font-size:var(--fs-14); font-weight:var(--fw-judul); line-height:var(--lh-rapat); color:var(--c-ink); }
.rk-ringkasan .rk-ikon { width:30px; height:30px; flex:none; border-radius:var(--r-sm); }
.rk-ringkasan .rk-ikon.is-merah { background:var(--c-kritis-bg); color:var(--c-kritis); } .rk-ringkasan .rk-ikon.is-biru { background:var(--c-blue-soft); color:var(--c-blue); }
.rk-ringkasan .rk-ikon.is-jingga { background:var(--c-tinggi-bg); color:var(--c-tinggi); } .rk-ringkasan .rk-ikon.is-hijau { background:var(--c-rendah-bg); color:var(--c-rendah-tx); }
.rk-ringkasan :is(.rk-kpi, .rk-viral) .rk-judul-aksi, .fd .rk-ringkasan .rk-kpi a.rk-judul-aksi { display:inline-flex; align-items:center; text-align:left; gap:2px; padding:0; border:0; background:none; font:inherit; font-weight:var(--fw-judul); color:inherit; text-decoration:none; cursor:pointer; }
.rk-ringkasan :is(.rk-kpi, .rk-viral) .rk-judul-teks { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; } .rk-ringkasan :is(.rk-kpi, .rk-viral) .rk-judul-aksi svg { flex:none; color:var(--c-ink-2); transition:transform var(--t-cepat); } .rk-ringkasan :is(.rk-kpi, .rk-viral) .rk-judul-aksi:hover { color:var(--c-blue-hover); text-decoration:none; } .rk-ringkasan :is(.rk-kpi, .rk-viral) .rk-judul-aksi:hover svg { color:var(--c-blue-hover); transform:translateX(2px); }
.rk-ringkasan :is(.rk-kpi, .rk-viral) .rk-judul-aksi:focus-visible { outline:2px solid var(--c-blue); outline-offset:2px; border-radius:var(--r-xs); }
.rk-ringkasan .rk-kpi .rk-cip { display:inline-flex; align-items:center; gap:var(--sp-1); min-height:24px; padding:0 var(--sp-2); font-size:var(--fs-13); }
.rk-ringkasan .rk-cip.is-jingga { background:var(--c-tinggi-bg); color:var(--c-tinggi-tx); } .rk-ringkasan .rk-cip.is-hijau { background:var(--c-rendah-bg); color:var(--c-rendah-tx); }
/* Tooltip pil kartu angka: langsung muncul saat hover/fokus, rata kanan dengan pil supaya tidak keluar layar. */
.rk-ringkasan .rk-kpi .rk-cip[data-tip] { position:relative; } .rk-ringkasan .rk-kpi span.rk-cip[data-tip] { cursor:help; }
.rk-ringkasan .rk-kpi .rk-cip[data-tip]::after { content:attr(data-tip); position:absolute; z-index:30; top:calc(100% + 6px); right:0; width:max-content; max-width:min(260px, 80vw); padding:var(--sp-2) var(--sp-3); border-radius:var(--r-md); background:var(--c-ink); color:#fff; font-size:var(--fs-12); font-weight:var(--fw-label); line-height:1.45; white-space:normal; text-align:left; box-shadow:var(--sh-1); pointer-events:none; opacity:0; visibility:hidden; transition:opacity var(--t-cepat); }
.rk-ringkasan .rk-kpi .rk-cip[data-tip]:is(:hover, :focus-visible)::after { opacity:1; visibility:visible; }
.rk-ringkasan .rk-kpi .rk-nilai { display:flex; flex-wrap:wrap; align-items:center; gap:var(--sp-1) var(--sp-3); min-height:34px; padding:0; border-radius:0; background:none; }
.rk-ringkasan .rk-kpi .rk-nilai b { flex:none; font-size:var(--fs-28); }
.rk-ringkasan .rk-kpi .rk-vis { flex:1 1 56px; min-width:0; }
.rk-ringkasan .rk-kpi .rk-sen-bar, .rk-ringkasan .rk-kpi .rk-tumpuk-tiket { display:flex; gap:2px; height:10px; border-radius:var(--r-pill); overflow:hidden; background:var(--c-line-2); }
.rk-ringkasan .rk-kpi .rk-tumpuk-tiket i { display:block; height:100%; min-width:3px; }
.rk-ringkasan .rk-kpi .rk-spark { display:block; height:34px; overflow:visible; }
.rk-ringkasan .rk-kpi .rk-rentang { position:relative; height:30px; }
.rk-ringkasan .rk-kpi .rk-rentang::before { content:''; position:absolute; left:0; right:0; top:12px; height:6px; border-radius:var(--r-xs); background:var(--c-line); }
.rk-ringkasan .rk-kpi .rk-rentang i { position:absolute; top:15px; width:16px; height:16px; margin:calc(var(--sp-2) * -1) 0 0 calc(var(--sp-2) * -1); border-radius:50%; background:var(--c-blue); border:3px solid #fff; box-shadow:0 0 0 1px var(--c-blue); box-sizing:border-box; }
.rk-ringkasan .rk-kpi .rk-lg { display:flex; flex-wrap:wrap; align-items:center; gap:var(--sp-1) var(--sp-4); font-size:var(--fs-13); font-weight:var(--fw-label); line-height:var(--lh-rapat); color:var(--c-ink-2); font-variant-numeric:tabular-nums; }
.rk-ringkasan .rk-kpi .rk-lg > span { display:inline-flex; align-items:center; gap:var(--sp-1); min-width:0; } .rk-ringkasan .rk-kpi .rk-lg svg { flex:none; }
.rk-ringkasan .rk-kpi .rk-kpi-ket { margin-top:0; padding-top:2px; font-size:var(--fs-13); font-weight:var(--fw-label); line-height:var(--lh-rapat); color:var(--c-ink-2); }
.fd .rk-ringkasan .rk-kpi .rk-lg a { color:inherit; text-decoration:none; } .fd .rk-ringkasan .rk-kpi .rk-lg a:hover { text-decoration:underline; }
/* Kartu sempit: ikon hiasan mengalah dulu supaya judul dan pil tetap muat sebaris. */
@container (max-width:200px) { .rk-ringkasan .rk-kpi .rk-ikon { display:none; } .rk-ringkasan .rk-kpi .rk-cip { padding:0 var(--sp-2); font-size:var(--fs-12); } }
@media (max-width:480px) { .rk-ringkasan .rk-kpi { grid-template-columns:minmax(0,1fr); } }
@media (max-width:1100px) { .rk-ringkasan .rk-kpi .rk-nilai b { font-size:var(--fs-28); } }
@media (min-width:761px) and (max-height:800px) {
  .rk-ringkasan .rk-kpi-butir { gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); } .rk-ringkasan .rk-kpi .rk-kepala { min-height:26px; } .rk-ringkasan .rk-ikon { width:26px; height:26px; border-radius:var(--r-sm); }
  .rk-ringkasan .rk-kpi .rk-nilai { min-height:28px; } .rk-ringkasan .rk-kpi .rk-nilai b { font-size:var(--fs-28); } .rk-ringkasan .rk-kpi .rk-spark { height:28px; } .rk-ringkasan .rk-kpi .rk-rentang { height:26px; } .rk-ringkasan .rk-kpi .rk-rentang::before { top:10px; } .rk-ringkasan .rk-kpi .rk-rentang i { top:13px; }
}
/* Keadaan kosong: teks pendek, bukan angka besar (setelah semua aturan ukuran angka agar menang). */
.rk-ringkasan .rk-kpi .rk-nilai.rk-kosong b { flex:1 1 auto; min-width:0; font-size:var(--fs-20); font-weight:var(--fw-judul); letter-spacing:0; line-height:var(--lh-rapat); white-space:normal; color:var(--c-ink); }
/* Legenda Tiket selalu 2x2: >=350px label panjang; di bawahnya label pendek, <210px juga dirapatkan. */
.rk-ringkasan .rk-kpi .rk-lg.rk-lg-tiket { display:grid; grid-template-columns:repeat(2,minmax(0,max-content)); gap:var(--sp-1) var(--sp-4); }
.rk-ringkasan .rk-kpi .rk-lg-tiket > span { min-width:0; white-space:nowrap; }
.rk-ringkasan .rk-kpi .rk-lg-tiket a { min-width:0; overflow:hidden; text-overflow:ellipsis; } /* pengaman angka sangat besar: terpotong rapi dengan elipsis, tidak keluar kartu */
.rk-ringkasan .rk-kpi .rk-lg-pendek { display:none; }
@container (max-width:349px) { .rk-ringkasan .rk-kpi .rk-lg-panjang { display:none; } .rk-ringkasan .rk-kpi .rk-lg-pendek { display:inline; } }
@container (max-width:209px) { .rk-ringkasan .rk-kpi .rk-lg.rk-lg-tiket { grid-template-columns:repeat(2,minmax(0,max-content)); justify-content:space-between; gap:var(--sp-1) var(--sp-3); font-size:var(--fs-12); } .rk-ringkasan .rk-kpi .rk-lg-tiket > span { gap:var(--sp-1); } } /* tetap 2x2 di kartu sempit; angka sangat besar terpotong elipsis */
.rk-ringkasan .rk-kpi .rk-titik { flex:none; width:8px; height:8px; border-radius:50%; }
/* Kartu kredit: dua panel berbagi tinggi kartu; yang besar persen terpakai. */
.rk-ringkasan .rk-kuota .rk-kepala { justify-content:flex-start; }
.rk-ringkasan .rk-cip-habis { display:inline-flex; align-items:center; gap:var(--sp-1); min-height:24px; padding:0 var(--sp-3); font-size:var(--fs-13); }
.rk-ringkasan .rk-krs { height:auto; gap:var(--sp-3); margin-top:var(--sp-3); overflow-y:auto; overflow-x:hidden; } /* isi lebih tinggi dari kartu: daftar menggulir di dalam kartu */
.rk-ringkasan .rk-kuota { gap:0; }
.rk-ringkasan .rk-kr { flex:1 0 auto; min-width:0; display:flex; flex-direction:column; justify-content:center; gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); border-radius:var(--r-lg); background:var(--c-bg-2); box-sizing:border-box; }
.rk-ringkasan .rk-kr-atas { display:flex; align-items:center; gap:var(--sp-3); }
.rk-ringkasan .rk-kr-nm { flex:1; min-width:0; display:flex; flex-direction:column; gap:1px; }
.rk-ringkasan .rk-kr-nm b { font-size:var(--fs-16); font-weight:var(--fw-judul); color:var(--c-navy); } .rk-ringkasan .rk-kr-nm small { font-size:var(--fs-13); font-weight:var(--fw-label); line-height:var(--lh-rapat); color:var(--c-ink-2); }
.rk-ringkasan .leaflet-control-attribution a { color:var(--c-ink); }
.rk-ringkasan .rk-kr-p { flex:none; white-space:nowrap; font-size:clamp(26px,15cqh,44px); font-weight:var(--fw-tebal); line-height:var(--lh-angka); letter-spacing:-.02em; font-variant-numeric:tabular-nums; color:var(--c-navy); }
.rk-ringkasan .rk-kr-p small { font-size:var(--fs-13); font-weight:var(--fw-label); letter-spacing:0; color:var(--c-ink-2); }
.rk-ringkasan .rk-sistem .rk-kr-p { font-size:clamp(22px,11cqh,32px); white-space:nowrap; } .rk-ringkasan .rk-sistem-cat { margin:0; font-size:var(--fs-13); line-height:var(--lh-rapat); color:var(--c-tinggi-tx); }
/* Kartu sistem: baris padat tanpa latar, dipisah garis tipis (seperti kartu kredit); isi muat tanpa gulir. */
/* container-type:normal: kontainer berukuran tidak ikut tinggi isinya, jadi di ponsel kotak ini bertinggi 0 dan barisnya tumpah menimpa footer. */
.rk-ringkasan .rk-sistem .rk-krs { gap:0; margin-top:0; overflow:visible; min-height:0; container-type:normal; }
.rk-ringkasan .rk-sistem .rk-kr { flex:none; justify-content:center; gap:0; padding:var(--sp-3) 0; border-radius:0; background:none; }
.rk-ringkasan .rk-sistem .rk-kr:first-child { padding-top:0; } .rk-ringkasan .rk-sistem .rk-kr:last-of-type { padding-bottom:0; }
.rk-ringkasan .rk-sistem .rk-kr + .rk-kr { border-top:1px solid var(--c-line-2); } /* garis hanya di antara baris, tidak menggantung di bawah */
.rk-ringkasan .rk-sistem .rk-kr-atas { align-items:center; gap:var(--sp-3); }
.rk-ringkasan .rk-sistem .rk-kr-nm { gap:0; }
.rk-ringkasan .rk-sistem .rk-kr-nm b { font-size:var(--fs-13); font-weight:var(--fw-label); line-height:var(--lh-rapat); }
.rk-ringkasan .rk-sistem .rk-kr-nm small { font-size:var(--fs-12); font-weight:var(--fw-isi); line-height:var(--lh-rapat); }
.rk-ringkasan .rk-sistem .rk-kr-p { font-size:var(--fs-20); line-height:var(--lh-rapat); }
.rk-ringkasan .rk-sistem .rk-sistem-cat { margin-top:var(--sp-3); }
.rk-ringkasan .rk-kr-bar { display:block; height:10px; border-radius:var(--r-pill); background:var(--c-line-2); overflow:hidden; }
.rk-ringkasan .rk-kr-bar > i { display:block; height:100%; border-radius:inherit; background:linear-gradient(90deg,var(--c-blue),var(--c-blue)); }
@media (max-width:760px) {
  .rk-ringkasan .rk-krs { flex:none; height:auto; overflow:visible; }
}
/* Perbaikan tata letak Ringkasan (tablet dan sentuh). Aturan paling akhir, sengaja di bawah semua blok lain. */
@media (min-width:761px) and (max-width:1100px) {
  .rk-ringkasan .rk-kpi { grid-template-columns:repeat(2,minmax(0,1fr)); grid-auto-flow:row; grid-auto-columns:auto; }
  .rk-ringkasan .rk-kpi .rk-kepala { flex-wrap:nowrap; } .rk-ringkasan .rk-kpi .rk-kepala > h2 { min-width:0; } .rk-ringkasan .rk-kpi .rk-kepala > .rk-cip, .rk-ringkasan .rk-kpi .rk-kepala > .rk-teks:not(h2) { flex:none; }
  .rk-ringkasan .rk-tt-badan { min-height:210px; } .rk-ringkasan .rk-tt-bidang { padding-bottom:var(--sp-1); }
}
@media (min-width:761px) and (max-width:1399px) { .rk-ringkasan .rk-tt-badan { grid-template-columns:minmax(150px,38%) minmax(0,1fr); } }
@media (pointer:coarse), (max-width:1100px) {
  .rk-ringkasan .rk-kpi .rk-judul-aksi, .fd .rk-ringkasan .rk-kpi a.rk-judul-aksi, .rk-ringkasan .rk-lvi { padding-block:var(--sp-2); margin-block:calc(var(--sp-2) * -1); }
}
/* ===== Ringkasan desktop (>=1100px): peta jadi kartu terbesar, satu layar tanpa gulir halaman. =====
   Kanan-kiri 2fr:1fr; baris atas (tren | level) 2fr, baris bawah (peta | kredit) 3fr. Jarak antarkartu 16px, isi kartu 18px 20px,
   judul kartu 16px dan sebaris di tinggi kepala 32px supaya judul kiri dan kanan sejajar. */
@media (min-width:1100px) {
  .rk-ringkasan .rk-utama { grid-template-columns:minmax(0,2fr) minmax(0,1fr); grid-template-rows:minmax(220px,9fr) minmax(260px,11fr); grid-template-areas:"tren level" "peta kredit"; overflow:hidden auto; overscroll-behavior:contain; scrollbar-width:thin; margin:-2px calc(var(--sp-2) * -1) calc(var(--sp-4) * -1); padding:2px var(--sp-2) var(--sp-4); }
  .rk-ringkasan .rk-utama > #rk-grafik { grid-area:tren; } .rk-ringkasan .rk-utama > .rk-sebaran { grid-area:peta; } .rk-ringkasan .rk-utama > .rk-level { grid-area:level; } .rk-ringkasan .rk-utama > .rk-kuota { grid-area:kredit; }
  .rk-ringkasan .rk-utama:not(:has(> #rk-grafik)) > .rk-sebaran { grid-area:1 / 1 / 3 / 2; }
  .app-body .rk-ringkasan select.rk-tt-pilih { height:36px; min-height:36px; padding-block:0; }
  .rk-ringkasan .rk-tt-badan { flex:1 1 0; min-height:0; } .rk-ringkasan .rk-tt-bidang { padding-top:var(--sp-3); }
  .rk-ringkasan #rk-grafik:has(.rk-tt-rinci:not([hidden])) .rk-tt-badan { flex:none; height:190px; min-height:190px; }
  /* Peta: kepala satu baris (judul, legenda, tautan, pilihan tampilan), lalu peta atau daftar mengisi seluruh sisa kartu. */
  .rk-ringkasan .rk-sebaran { container-type:inline-size; }
  .rk-ringkasan .rk-sebaran .rk-kepala { flex-wrap:nowrap; gap:var(--sp-2) var(--sp-4); } .rk-ringkasan .rk-sebaran .rk-kepala h2 { flex:0 1 auto; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; } /* judul yang mengalah di depan pilihan Peta/Per Polda */ .rk-ringkasan .rk-sebaran .rk-kepala h2 small { display:inline; margin-left:var(--sp-2); }
  .rk-ringkasan .rk-sebaran .rk-pilih { flex:none; margin-left:auto; }
  .rk-ringkasan .rk-sebaran-isi { flex:1 1 0; min-height:0; }
  .rk-ringkasan #rk-peta { flex:1 1 0; min-height:0; height:auto; }
  .rk-ringkasan .rk-sebaran .rk-gulir { flex:1 1 0; min-height:0; }
  /* Kolom kanan: isi level di tengah sisa kartu; kredit/status membagi sisa tinggi rata, legenda tetap di dasar. */
  .rk-ringkasan .rk-level, .rk-ringkasan .rk-kuota { justify-content:flex-start; }
  /* Kartu status: sisa tinggi dibagi rata ke tiap baris (isi di tengah barisnya), teks ikut tinggi kartu. */
  .rk-ringkasan .rk-sistem .rk-krs { flex:1 1 0; container-type:size; }
  .rk-ringkasan .rk-sistem .rk-kr { flex:1 1 0; min-height:0; padding:0; }
  .rk-ringkasan .rk-sistem .rk-kr-nm b { font-size:clamp(14px,7cqh,16px); } .rk-ringkasan .rk-sistem .rk-kr-nm small { font-size:13px; }
  .rk-ringkasan .rk-sistem .rk-kr-p { font-size:clamp(20px,min(13cqh,8.5cqi),32px); } /* ikut lebar juga: di kartu sempit label tetap satu baris */
  /* Strip angka: lebih pendek, isi tetap beranatomi sama. */
  .rk-ringkasan .rk-kpi-butir { gap:var(--sp-2); padding:var(--sp-3) var(--sp-4); } .rk-ringkasan .rk-kpi .rk-kepala { min-height:26px; } .rk-ringkasan .rk-ikon { width:26px; height:26px; border-radius:var(--r-sm); }
  .rk-ringkasan .rk-kpi .rk-nilai { min-height:28px; } .rk-ringkasan .rk-kpi .rk-nilai b { font-size:var(--fs-28); } .rk-ringkasan .rk-kpi .rk-spark { height:28px; } .rk-ringkasan .rk-kpi .rk-rentang { height:26px; } .rk-ringkasan .rk-kpi .rk-rentang::before { top:10px; } .rk-ringkasan .rk-kpi .rk-rentang i { top:13px; }
  .rk-ringkasan .rk-kpi .rk-kpi-ket { padding-top:0; }
}
/* Tablet dan ponsel: kedua panel Sebaran setinggi tetap, jadi kartu tidak berubah tinggi saat Peta/Per Polda ditukar; daftar panjang digulir di dalam. */
@media (max-width:1100px) { .rk-ringkasan .rk-sebaran-isi { height:380px; } .rk-ringkasan #rk-peta { flex:1 1 0; min-height:0; height:auto; } .rk-ringkasan .rk-sebaran .rk-gulir { flex:1 1 0; min-height:0; max-height:none; overflow-y:auto; } }
/* Layar 1100-1279: kartu angka sempit, isi dirapatkan supaya legenda Tiket tetap 2x2 utuh. */
@media (min-width:1100px) and (max-width:1279px) { .rk-ringkasan .rk-kpi-butir { padding:var(--sp-3) var(--sp-3); } }
@media (min-width:1100px) and (min-height:761px) { .rk-ringkasan, .rk-ringkasan .rk-utama, .rk-ringkasan .rk-kpi { gap:var(--sp-4); } }
/* ===== Ringkasan v3: bahasa visual kartu dasbor bersih (kepala berjudul + garis pemisah, badan lega, kartu kredit beraksen). =====
   Semua kartu grid: kepala 52px (judul kiri, kontrol kanan), garis 1px, lalu badan berpadding 14px 20px 18px. Radius 16px, bayangan sama. */
.rk-ringkasan .fd-card, .rk-ringkasan .rk-kpi-butir { border-radius:var(--r-lg); }
.rk-ringkasan .rk-utama .rk-kartu { padding:0; gap:0; } .rk-ringkasan .rk-sebaran { container-type:inline-size; }
.rk-ringkasan .rk-utama .rk-kartu > .rk-kepala, .rk-ringkasan .rk-utama .rk-kartu > .rk-tt-kepala { box-sizing:border-box; flex:none; height:60px; min-height:60px; margin:0; padding:0 var(--sp-5); flex-wrap:nowrap; align-items:center; border-bottom:1px solid var(--c-bg); }
.rk-ringkasan .rk-utama .rk-kartu > .rk-tt-kepala { display:grid; }
.rk-ringkasan .rk-utama .rk-kartu h2 { font-size:var(--fs-16); font-weight:var(--fw-judul); line-height:var(--lh-rapat); }
.rk-ringkasan .rk-tren > .rk-tt { padding:var(--sp-4) var(--sp-5) var(--sp-5); } .rk-ringkasan .rk-tren > .rk-tt-kosong { padding:var(--sp-4) var(--sp-5); }
.rk-ringkasan .rk-sebaran-isi, .rk-ringkasan .rk-kuota .rk-kt, .rk-ringkasan .rk-kuota .rk-krs { box-sizing:border-box; padding:var(--sp-4) var(--sp-5) var(--sp-5); }
.rk-ringkasan #rk-peta { border-radius:var(--r-md); }
/* Kaki kedua panel Sebaran setinggi sama (legenda + Peta lengkap / catatan daftar), jadi peta dan daftar mendapat tinggi yang sama. */
.rk-ringkasan .rk-sebaran-kaki { flex:none; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:var(--sp-1) var(--sp-3); min-height:20px; margin:0; font-size:var(--fs-12); line-height:20px; }
.rk-ringkasan .rk-peta-leg { display:flex; flex-wrap:wrap; gap:0 var(--sp-3); } .rk-ringkasan .rk-peta-leg > span { display:inline-flex; align-items:center; white-space:nowrap; }
.fd .rk-ringkasan .rk-peta-penuh { display:inline-flex; align-items:center; gap:2px; margin-left:auto; color:var(--c-blue-hover); font-weight:var(--fw-label); text-decoration:none; white-space:nowrap; } .fd .rk-ringkasan .rk-peta-penuh:hover { text-decoration:underline; }
/* Sebaran di kartu sempit (tablet, ponsel): keterangan judul disembunyikan supaya kepala tetap satu baris. */
@container (max-width:760px) { .rk-ringkasan .rk-sebaran .rk-kepala h2 small { display:none; } }
/* Kartu angka: lingkaran ikon berwarna lembut, isi rapat. */
.rk-ringkasan .rk-kpi-butir { padding:var(--sp-3) var(--sp-5); }
.rk-ringkasan .rk-ikon { width:30px; height:30px; border-radius:50%; }
@media (min-width:1100px) { .rk-ringkasan .rk-ikon { width:30px; height:30px; border-radius:50%; } .rk-ringkasan .rk-kpi .rk-kepala { min-height:30px; } .rk-ringkasan .rk-kpi-butir { padding:var(--sp-3) var(--sp-5); gap:var(--sp-2); } }
@media (min-width:1100px) and (max-width:1279px) { .rk-ringkasan .rk-kpi-butir { padding:var(--sp-3) var(--sp-3); } }
/* Layar pendek (<=850px): kepala kartu 52px, isi dirapatkan, baris atas sedikit lebih tinggi supaya donat level tetap terbaca. */
@media (min-width:1100px) and (max-height:850px) {
  .rk-ringkasan .rk-utama { grid-template-rows:minmax(236px,9fr) minmax(250px,11fr); }
  .rk-ringkasan .rk-utama .rk-kartu > .rk-kepala, .rk-ringkasan .rk-utama .rk-kartu > .rk-tt-kepala { height:52px; min-height:52px; }
  .rk-ringkasan .rk-tren > .rk-tt { padding:var(--sp-3) var(--sp-5) var(--sp-4); } .rk-ringkasan .rk-sebaran-isi, .rk-ringkasan .rk-kuota .rk-kt, .rk-ringkasan .rk-kuota .rk-krs { padding:var(--sp-3) var(--sp-5) var(--sp-4); }
  .rk-ringkasan .rk-lvl-isi { padding:var(--sp-3) var(--sp-5) var(--sp-3); }
  .rk-ringkasan .rk-kpi-butir { padding:var(--sp-3) var(--sp-4); gap:var(--sp-1); }
}
@media (min-width:1100px) and (max-width:1439px) { .rk-ringkasan .rk-kpi .rk-nilai.rk-kosong b { font-size:var(--fs-16); } }
/* Topik dipilih (?isu=): kartu rincian butuh baris lebih tinggi dan digulir di dalamnya, tidak bocor ke kartu peta. */
@media (min-width:1100px) {
  .rk-ringkasan .rk-utama:has(> .rk-kendali) { grid-template-rows:minmax(320px,3fr) minmax(200px,2fr); }
  .rk-ringkasan #rk-grafik.rk-kendali { overflow:hidden auto; } .rk-ringkasan .rk-kendali:has(> svg.gj) > h2 { -webkit-line-clamp:2; }
}
/* Kartu kredit putih: busur setengah lingkaran di tengah, keterangan sisa, dua petak Pengambilan data | Autonomus di dasar. */
.rk-ringkasan .rk-kt { flex:1 1 0; min-height:0; min-width:0; display:flex; flex-direction:column; }
.rk-ringkasan .rk-kt-alat { --k:var(--c-blue); --k2:#7FB0FF; position:relative; flex:1 1 0; min-height:0; display:flex; flex-direction:column; align-items:center; justify-content:center; }
.rk-ringkasan .rk-kt-alat.is-hampir { --k:var(--c-sedang); --k2:#FBBF77; } .rk-ringkasan .rk-kt-alat.is-habis { --k:var(--c-kritis); --k2:#F59A9A; }
.rk-ringkasan .rk-kt-gauge { position:relative; container-type:inline-size; height:100%; max-width:min(100%,280px); aspect-ratio:120/66; }
.rk-ringkasan .rk-kt-busur { display:block; width:100%; height:100%; overflow:visible; }
.rk-ringkasan .rk-kt-busur path { fill:none; stroke-width:11; stroke-linecap:butt; } .rk-ringkasan .rk-kt-busur .trek { stroke:var(--c-line-2); }
.rk-ringkasan .rk-kt-busur .a { stroke:var(--k); } .rk-ringkasan .rk-kt-busur .b { stroke:var(--k2); }
.rk-ringkasan .rk-kt-p { display:flex; flex-direction:column; align-items:center; gap:2px; position:absolute; inset:auto 0 0; font-size:clamp(16px,16cqw,36px); font-weight:var(--fw-tebal); line-height:var(--lh-angka); letter-spacing:-.02em; white-space:nowrap; font-variant-numeric:tabular-nums; color:var(--c-navy); }
.rk-ringkasan .rk-kt-p small { font-size:var(--fs-13); font-weight:var(--fw-label); letter-spacing:0; color:var(--c-ink-2); }
.rk-ringkasan .rk-kt-sisa { margin:var(--sp-3) 0 0; text-align:center; font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--c-ink-2); }
.rk-ringkasan .rk-kt-leg { flex:none; list-style:none; margin:var(--sp-3) 0 0; padding:var(--sp-3) 0 0; border-top:1px solid var(--c-bg); display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); }
.rk-ringkasan .rk-kt-leg li { display:flex; flex-direction:column; align-items:flex-start; gap:2px; min-width:0; } .rk-ringkasan .rk-kt-leg li + li { padding-left:var(--sp-4); border-left:1px solid var(--c-bg); }
.rk-ringkasan .rk-kt-leg .nm { display:flex; align-items:center; font-size:var(--fs-13); font-weight:var(--fw-label); color:var(--c-ink-2); } .rk-ringkasan .rk-kt-leg .nm i { flex:none; display:block; width:8px; height:8px; margin-right:var(--sp-2); border-radius:50%; }
.rk-ringkasan .rk-kt-leg .nm i.a { background:var(--c-blue); } .rk-ringkasan .rk-kt-leg .nm i.b { background:#7FB0FF; }
.rk-ringkasan .rk-kt-leg .v { max-width:100%; font-size:var(--fs-16); font-weight:var(--fw-judul); color:var(--c-navy); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-variant-numeric:tabular-nums; } .rk-ringkasan .rk-kt-leg .kr { font-weight:var(--fw-judul); }
.rk-ringkasan .rk-kt-tgl { display:block; font-size:var(--fs-12); color:var(--c-ink-2); }
/* Legenda Pengambilan data/Autonomus: dua baris tunggal (nama kiri, nilai kanan) di semua lebar, sesuai acuan. */
.rk-ringkasan .rk-kuota .rk-kt-sisa { margin-top:var(--sp-2); }
.rk-ringkasan .rk-kuota .rk-kt-leg { grid-template-columns:minmax(0,1fr); gap:var(--sp-1); margin-top:var(--sp-2); padding-top:var(--sp-2); }
.rk-ringkasan .rk-kuota .rk-kt-leg li { flex-direction:row; flex-wrap:wrap; align-items:baseline; justify-content:space-between; column-gap:var(--sp-2); row-gap:0; }
.rk-ringkasan .rk-kuota .rk-kt-leg li + li { padding-left:0; border-left:0; }
.rk-ringkasan .rk-kuota .rk-kt-leg .nm { flex:none; font-size:var(--fs-12); } .rk-ringkasan .rk-kuota .rk-kt-leg .nm i { margin-right:6px; }
/* Label "Pengambilan data" panjang: angka turun ke baris berikutnya bila tidak muat, tidak dipotong. */
.rk-ringkasan .rk-kuota .rk-kt-leg .v { margin-left:auto; font-size:var(--fs-13); font-variant-numeric:normal; text-align:right; overflow:visible; }
@media (max-width:760px) { .rk-ringkasan .rk-kt { flex:none; } .rk-ringkasan .rk-kt-alat { flex:none; padding:var(--sp-2) 0; } }
/* Dialog rincian: judul kiri; keterangan periode di kanan tepat di kiri tombol Tutup. Hierarki: 20px/800 judul dialog, 16px/700 judul bagian, 13px keterangan, 14px/600 judul butir, 12px meta. */
.rk-dialog-kepala { justify-content:flex-start; } .rk-dialog-kepala h2 { margin-right:auto; } .rk-dialog-kepala > form { margin:0; flex:none; }
.rk-dialog-kepala .rk-dialog-sejak { flex:0 1 auto; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:var(--fs-13); font-weight:var(--fw-label); color:var(--fd-muted); }
.rk-dialog .pc-kepala h2 { font-size:var(--fs-16); font-weight:var(--fw-judul); } .rk-dialog .pc-kepala p { font-size:var(--fs-13); line-height:var(--lh-isi); }
/* 10 topik teramai: tanpa kartu di dalam dialog; judul + keterangan, lalu daftar langsung. */
.rk-dialog:has(> #rk-top-rinci:not([hidden])) { background:#fff; } .rk-dialog:has(> #rk-top-rinci:not([hidden])) .rk-dialog-kepala { background:#fff; }
.rk-dialog > #rk-top-rinci { margin-top:0; padding:0; gap:var(--sp-2); background:none; box-shadow:none; border:0; border-radius:0; }
#rk-top-rinci .rk-top-besar { margin:0; }
.rk-top-besar > li { grid-template-columns:28px minmax(0,1fr) auto; grid-template-areas:none; align-items:baseline; gap:0 var(--sp-3); padding:var(--sp-3) 0; border-top:1px solid var(--c-bg); }
.rk-top-besar > li:first-child { padding-top:var(--sp-3); border-top:0; }
.rk-top-besar > li > .rk-top-no { grid-row:1; grid-column:1; font-size:var(--fs-13); line-height:var(--lh-isi); text-align:right; color:var(--c-ink-2); }
.rk-top-besar > li > .rk-top-nama { grid-row:1; grid-column:2 / -1; font-size:var(--fs-14); font-weight:var(--fw-label); line-height:var(--lh-isi); }
.rk-top-besar > li > .rk-top-nama a { color:var(--c-blue-hover); text-decoration:none; } .rk-top-besar > li > .rk-top-nama a:hover { text-decoration:underline; }
.rk-top-besar > li > .rk-top-meta { grid-row:2; grid-column:2 / -1; margin-top:var(--sp-1); font-size:var(--fs-12); }
.rk-top-besar > li > i { grid-row:3; grid-column:2; align-self:center; height:4px; margin-top:var(--sp-2); }
.rk-top-besar > li > b { grid-row:3; grid-column:3; margin-top:var(--sp-2); font-size:var(--fs-13); font-weight:var(--fw-label); text-align:left; font-variant-numeric:tabular-nums; color:var(--c-navy); }
.rk-top-besar > li > .rk-top-kasus { grid-column:2 / -1; margin-top:2px; } .rk-top-kasus summary { font-size:var(--fs-12); color:var(--c-ink-2); }
@media (max-width:760px) { .rk-dialog-kepala { flex-wrap:wrap; gap:2px var(--sp-3); } .rk-dialog-kepala h2 { flex:1 1 0; min-width:0; } .rk-dialog-kepala > form { order:2; margin-left:auto; } .rk-dialog-kepala .rk-dialog-sejak { order:3; flex:1 0 100%; margin:0; } }
/* Level sentimen: satu baris per level, bilah sebanding jumlah; baris dibagi rata sepanjang badan kartu. */
.rk-ringkasan .rk-lvl-isi { flex:1 1 0; min-height:0; box-sizing:border-box; display:flex; flex-direction:column; padding:var(--sp-4) var(--sp-5) var(--sp-4); }
.rk-ringkasan .rk-lvl-baris { flex:1 1 0; min-height:0; list-style:none; margin:0; padding:0; display:flex; flex-direction:column; justify-content:space-evenly; gap:var(--sp-2); }
.rk-ringkasan .rk-lvl-baris li { display:flex; min-width:0; }
.rk-ringkasan .rk-lvi { display:grid; grid-template-columns:18px 64px minmax(0,1fr) 40px; align-items:center; gap:0 var(--sp-3); width:100%; min-width:0; text-decoration:none; color:var(--c-ink); }
.fd .rk-ringkasan a.rk-lvi { color:var(--c-ink); } .fd .rk-ringkasan a.rk-lvi:hover .nm { text-decoration:underline; }
.rk-ringkasan .rk-lvi svg { width:18px; height:18px; }
.rk-ringkasan .rk-lvi .nm { font-size:var(--fs-14); font-weight:var(--fw-label); color:var(--c-ink); }
.rk-ringkasan .rk-lvi .bar { display:block; height:8px; border-radius:var(--r-pill); background:var(--c-bg); overflow:hidden; } .rk-ringkasan .rk-lvi .bar i { display:block; height:100%; min-width:0; border-radius:var(--r-pill); }
.rk-ringkasan .rk-lvi .num { text-align:right; font-size:var(--fs-16); font-weight:var(--fw-tebal); line-height:var(--lh-angka); font-variant-numeric:tabular-nums; color:var(--c-ink); }
.rk-ringkasan .rk-lvl-ringkas { flex:none; margin:var(--sp-2) 0 0; padding-top:var(--sp-3); border-top:1px solid var(--c-bg); font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--c-ink-2); }
@media (max-width:760px) { .rk-ringkasan .rk-lvl-isi { flex:none; } .rk-ringkasan .rk-lvl-baris { flex:none; gap:var(--sp-4); padding:var(--sp-1) 0 var(--sp-2); } }
/* Rebalans v4: kurva tren lebih besar (kepala 56px, isi dirapatkan), strip angka lebih pendek, kepala kartu angka tidak turun baris. */
@media (min-width:1100px) {
  .rk-ringkasan .rk-utama .rk-kartu > .rk-kepala, .rk-ringkasan .rk-utama .rk-kartu > .rk-tt-kepala { height:56px; min-height:56px; }
  .rk-ringkasan .rk-tren > .rk-tt { padding:var(--sp-3) var(--sp-5) var(--sp-4); } .rk-ringkasan .rk-tt-bidang { padding-top:var(--sp-2); gap:var(--sp-2); }
  .rk-ringkasan .rk-kpi-butir { padding:var(--sp-2) var(--sp-4); gap:var(--sp-1); } .rk-ringkasan .rk-kpi .rk-kepala { min-height:26px; flex-wrap:nowrap; } .rk-ringkasan .rk-ikon { width:26px; height:26px; }
  .rk-ringkasan .rk-kpi .rk-nilai { min-height:26px; } .rk-ringkasan .rk-kpi .rk-kpi-ket { line-height:var(--lh-rapat); }
  .rk-ringkasan .rk-kpi .rk-lg.rk-lg-tiket { gap:2px var(--sp-4); }
  .rk-ringkasan .rk-kpi .rk-kepala > h2 { flex:0 1 auto; min-width:0; white-space:nowrap; } .rk-ringkasan .rk-kpi .rk-judul-aksi { max-width:100%; }
  .rk-ringkasan .rk-kpi .rk-kepala > .rk-cip { flex:none; }
}
@media (min-width:1100px) and (max-width:1279px) { .rk-ringkasan .rk-kpi-butir { padding:var(--sp-2) var(--sp-3); } .rk-ringkasan .rk-kpi .rk-kepala { gap:var(--sp-1) var(--sp-2); } .rk-ringkasan .rk-kpi .rk-cip { padding:0 var(--sp-2); font-size:var(--fs-12); } }
@media (min-width:1100px) and (max-height:850px) {
  .rk-ringkasan .rk-utama { grid-template-rows:minmax(236px,10fr) minmax(250px,11fr); }
  .rk-ringkasan .rk-utama .rk-kartu > .rk-kepala, .rk-ringkasan .rk-utama .rk-kartu > .rk-tt-kepala { height:52px; min-height:52px; }
  .rk-ringkasan .rk-tren > .rk-tt { padding:var(--sp-2) var(--sp-5) var(--sp-3); }
}
/* Keterangan 10 topik teramai di kaki dialog; keterangan periode di kepala berbentuk pil. */
.rk-top-kaki { position:sticky; bottom:-20px; z-index:1; margin:var(--sp-2) calc(var(--sp-5) * -1) calc(var(--sp-5) * -1); padding:var(--sp-3) var(--sp-5) var(--sp-4); background:#fff; border-top:1px solid var(--c-bg); font-size:var(--fs-12); line-height:var(--lh-isi); color:var(--c-ink-2); }
.rk-dialog-kepala .rk-dialog-sejak { display:inline-flex; align-items:center; gap:var(--sp-2); flex:0 1 auto; height:32px; padding:0 var(--sp-3); border-radius:var(--r-pill); background:var(--c-bg); color:var(--c-ink-2); font-size:var(--fs-13); font-weight:var(--fw-label); }
.rk-dialog-kepala .rk-dialog-sejak::before { content:''; flex:none; width:7px; height:7px; border-radius:50%; background:var(--c-blue); }
.rk-dialog:has(> #rk-top-rinci:not([hidden])) .rk-dialog-sejak { background:var(--c-bg); }
@media (min-width:1100px) and (max-height:850px) { .rk-ringkasan .rk-sistem .rk-kr { padding:var(--sp-3) 0; } .rk-ringkasan .rk-sistem .rk-kr:first-child { padding-top:0; } }
.rk-top-ket { margin:0 0 var(--sp-1); font-size:var(--fs-14); line-height:var(--lh-isi); color:var(--fd-muted); }

.rk-ringkasan .rk-kpi .rk-lg.rk-lg-satu { flex-wrap:nowrap; min-width:0; } .rk-ringkasan .rk-kpi .rk-lg-satu > span { flex:1 1 auto; } .rk-ringkasan .rk-kpi .rk-lg-satu em { font-style:normal; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.rk-ringkasan .rk-kpi .rk-lg.rk-lg-sen { flex-wrap:nowrap; gap:var(--sp-3); white-space:nowrap; } /* netral dan positif sebaris */
.rk-wr-ubin { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:var(--sp-3); margin:var(--sp-4) 0 0; } .rk-wr-ubin > div, .rk-wr-kotak { background:var(--c-bg-2); border-radius:var(--r-md); padding:var(--sp-3) var(--sp-4); min-width:0; } .rk-wr-ubin small, .rk-wr-kotak small { display:block; font-size:var(--fs-12); line-height:16px; color:var(--c-ink-2); font-weight:var(--fw-label); } .rk-wr-ubin b { display:block; margin-top:var(--sp-1); font-size:var(--fs-20); line-height:24px; font-weight:var(--fw-tebal); font-variant-numeric:tabular-nums; }
.rk-wr-dua { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:var(--sp-3); margin-top:var(--sp-4); } .rk-wr-kotak { display:flex; flex-direction:column; gap:var(--sp-2); } .rk-wr-kotak small { margin:0; } .rk-wr-kotak p { margin:0; font-size:var(--fs-14); line-height:20px; display:flex; gap:var(--sp-2); justify-content:space-between; } .rk-wr-kotak .rk-wr-ket { display:block; font-size:var(--fs-13); color:var(--c-ink-2); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; } .rk-wr-kotak .rk-wr-ket:last-child { display:flex; }
.rk-pil-polda { display:inline-flex; align-items:center; gap:var(--sp-1); font-size:var(--fs-12); font-weight:var(--fw-label); padding:2px var(--sp-2); border-radius:var(--r-pill); background:var(--c-blue-soft); color:var(--c-blue-hover); white-space:nowrap; max-width:100%; } .rk-pil-polda svg { flex:none; }
.rk-wr-daftar { list-style:none; margin:var(--sp-4) 0 0; padding:0; } .rk-wr-daftar li { display:grid; grid-template-columns:96px minmax(0,1fr) max-content 112px; align-items:center; gap:0 var(--sp-3); padding:var(--sp-3) 0; border-bottom:1px solid var(--c-bg); font-size:var(--fs-13); line-height:20px; } .rk-wr-daftar li:last-child { border-bottom:0; } .rk-wr-sat { overflow:visible; white-space:nowrap; } .rk-wr-judul { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; color:var(--c-ink-2); } .rk-wr-dur { text-align:right; white-space:nowrap; font-weight:var(--fw-judul); font-variant-numeric:tabular-nums; } .rk-wr-dur.is-lewat { color:var(--c-kritis-tx); } .rk-wr-daftar .rk-lv-bar { grid-column:1 / -1; height:6px; margin-top:var(--sp-2); }
@media (max-width:760px) { .rk-wr-ubin { gap:var(--sp-2); } .rk-wr-ubin > div { padding:var(--sp-3); } .rk-wr-ubin b { font-size:var(--fs-16); line-height:20px; } .rk-wr-dua { grid-template-columns:1fr; } .rk-wr-daftar li { grid-template-columns:minmax(0,1fr) auto; row-gap:var(--sp-2); } .rk-wr-no { grid-area:1/1; } .rk-wr-dur { grid-area:1/2; } .rk-wr-judul { grid-area:2/1/3/3; white-space:normal; } .rk-wr-sat { grid-area:3/1/4/3; } .rk-wr-daftar .rk-lv-bar { grid-area:4/1/5/3; margin-top:2px; } }
/* v7: ponsel dan tablet (bilah bawah tampil <=1023px) + dialog waktu respons. Desktop tidak tersentuh. */
.rk-dialog:has(> #rk-respons-rinci:not([hidden])) { background:#fff; } .rk-dialog:has(> #rk-respons-rinci:not([hidden])) .rk-dialog-kepala { background:#fff; }
.rk-dialog > #rk-respons-rinci { margin:0; padding:var(--sp-5) var(--sp-6) var(--sp-6); display:block; background:none; box-shadow:none; border:0; border-radius:0; } .rk-dialog > #rk-respons-rinci .rk-top-ket { margin:0; } .rk-dialog > #rk-respons-rinci .pc-catatan { margin:var(--sp-4) 0 0; }
.rk-dialog:has(> #rk-respons-rinci:not([hidden])) { padding:0; } .rk-dialog:has(> #rk-respons-rinci:not([hidden])) .rk-dialog-kepala { top:0; margin:0; padding:var(--sp-4) var(--sp-6) var(--sp-3); }
@media (max-width:760px) { .rk-dialog > #rk-respons-rinci { padding:var(--sp-5) var(--sp-4) var(--sp-6); } .rk-dialog:has(> #rk-respons-rinci:not([hidden])) .rk-dialog-kepala { padding:var(--sp-4) var(--sp-4) var(--sp-3); } }
@media (min-width:761px) and (max-width:1099.98px) { .rk-ringkasan .rk-utama { grid-template-rows:minmax(340px,auto) minmax(320px,auto) minmax(400px,auto) minmax(220px,auto) minmax(360px,auto); } } /* urutan kartu: Tren, Data Potensi Viral, Sebaran, Level, kredit/status; baris kelima untuk kartu kredit supaya tidak setinggi 0 */
@media (max-width:1099.98px) { .rk-ringkasan .rk-kt-gauge { width:min(100%,200px); height:auto; margin:0 auto; } .rk-ringkasan .rk-kt, .rk-ringkasan .rk-kt-alat { flex:none; } .rk-ringkasan .rk-kt-alat { padding:var(--sp-2) 0; } .rk-ringkasan .rk-krs { flex:none; height:auto; overflow:visible; } }
@media (max-width:760px) {
  .rk-ringkasan .rk-kartu, .rk-ringkasan .rk-kt, .rk-ringkasan .rk-lvl-isi { box-sizing:border-box; }
  .rk-ringkasan .rk-utama { gap:var(--sp-4); }
  .rk-ringkasan .rk-kt-sisa { margin-top:var(--sp-2); }
  .rk-ringkasan .rk-lvl-isi { padding:var(--sp-3) var(--sp-5) var(--sp-5); }
  .rk-ringkasan .rk-lvl-baris { gap:var(--sp-3); padding:0; }
  .rk-ringkasan .rk-lvi { grid-template-columns:18px 72px minmax(0,1fr) 3ch; gap:var(--sp-3); }
  .rk-ringkasan .rk-lvi .num { text-align:right; font-variant-numeric:tabular-nums; }
  .rk-ringkasan .rk-lvl-ringkas { margin-top:var(--sp-3); padding-top:var(--sp-3); }
  .rk-ringkasan .rk-utama .rk-kartu > .rk-tt-kepala { display:grid; grid-template-columns:auto minmax(0,1fr); grid-template-areas:"judul judul" "st alasan" "pilih pilih"; grid-auto-rows:auto; flex:none; height:auto !important; min-height:0 !important; align-items:center; gap:var(--sp-2) var(--sp-3); padding:var(--sp-4) var(--sp-5) var(--sp-3); }
  .rk-ringkasan .rk-tt-kepala .rk-tt-pilih { width:100%; min-width:0; height:40px; }
  .rk-ringkasan .rk-tren > .rk-tt { padding:var(--sp-3) var(--sp-5) var(--sp-5); } .rk-tt-topik { margin-top:0; }
  .rk-ringkasan .rk-viral .rk-viral-isi, .rk-ringkasan .rk-viral .rk-viral-baris { flex:none; } .rk-ringkasan .rk-viral .rk-viral-isi { padding:var(--sp-3) var(--sp-5) var(--sp-5); } .rk-ringkasan .rk-viral .rk-viral-baris { gap:var(--sp-3); } /* tanpa tinggi grid: kartu mengikuti isi, daftar tidak keluar kartu */
}
/* Data Potensi Viral: kolom kanan, paling banyak lima baris dibagi rata. */
.rk-ringkasan .rk-viral-isi { flex:1 1 0; min-height:0; box-sizing:border-box; display:flex; flex-direction:column; padding:var(--sp-3) var(--sp-5); }
.rk-ringkasan .rk-viral-baris { flex:1 1 0; min-height:0; list-style:none; margin:0; padding:0; display:flex; flex-direction:column; justify-content:space-evenly; gap:var(--sp-1); }
.rk-ringkasan .rk-viral-baris li { display:flex; min-width:0; }
.rk-ringkasan .rk-vi { display:grid; grid-template-columns:16px minmax(0,1fr) auto; align-items:center; gap:0 var(--sp-3); width:100%; min-width:0; text-decoration:none; color:var(--c-ink); }
.fd .rk-ringkasan a.rk-vi { color:var(--c-ink); } .fd .rk-ringkasan a.rk-vi:hover .nm { text-decoration:underline; }
.rk-ringkasan .rk-vi .nm { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:var(--fs-14); font-weight:var(--fw-label); }
.rk-ringkasan .rk-vi .num { font-size:var(--fs-16); font-weight:var(--fw-tebal); line-height:var(--lh-angka); font-variant-numeric:tabular-nums; white-space:nowrap; } .rk-ringkasan .rk-vi .num small { font-size:var(--fs-12); font-weight:var(--fw-label); color:var(--c-ink-2); }
.rk-ringkasan .rk-vi-meta { display:flex; flex-wrap:wrap; align-items:center; gap:var(--sp-1) var(--sp-2); }
/* Paling banyak tiga topik: tinggi kartu dibagi sama rata antarbaris, dipisah garis. */
.rk-ringkasan .rk-viral-baris.is-lega { justify-content:flex-start; gap:0; }
.rk-ringkasan .rk-viral-baris.is-lega li { flex:1 0 auto; align-items:center; padding:6px 0; }
.rk-ringkasan .rk-viral-baris.is-lega li + li { border-top:1px solid var(--c-bg); }
.rk-ringkasan .is-lega .rk-vi { grid-template-columns:16px minmax(0,1fr); gap:var(--sp-1) var(--sp-3); align-items:start; }
.rk-ringkasan .is-lega .rk-vi > svg { margin-top:2px; }
.rk-ringkasan .is-lega .rk-vi .nm { display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:2; white-space:normal; line-height:1.35; }
.rk-ringkasan .is-lega .rk-vi-meta { grid-column:2; }
@media (min-width:1100px) and (max-height:850px) { .rk-ringkasan .is-lega:has(li:nth-child(3)) .rk-vi .nm { -webkit-line-clamp:1; } } /* tiga topik di layar pendek: satu baris judul supaya ketiganya muat */
.rk-ringkasan .rk-viral-kosong { flex:none; margin:0 0 var(--sp-2); font-size:var(--fs-13); line-height:var(--lh-isi); color:var(--c-ink-2); } .rk-ringkasan .rk-viral-kosong b { color:var(--c-ink); font-variant-numeric:tabular-nums; }
/* Kartu kosong: empat baris angka pantauan, tinggi kartu dibagi rata, dipisah garis seperti daftar lega. */
.rk-ringkasan .rk-viral-baris.is-pantau { justify-content:flex-start; gap:0; }
.rk-ringkasan .is-pantau li { flex:1 0 auto; align-items:center; padding:6px 0; }
.rk-ringkasan .is-pantau li + li { border-top:1px solid var(--c-bg); }
.rk-ringkasan .is-pantau .nm { font-weight:var(--fw-isi); }
/* ===== Susunan referensi (9 Des 2026), desktop >=1100px, satu layar tanpa gulir. =====
   Atas: empat kartu angka sebaris selebar halaman. Tengah: Tren topik (8/12) dan Data Potensi Viral (4/12) sama tinggi.
   Bawah: Sebaran (5/12), Level sentimen (3/12), kartu kredit/status (4/12) dalam satu baris, sama tinggi.
   Pembungkus strip angka dan isi utama dilebur (display:contents) supaya semua kartu berada di satu grid 12 kolom. */
@media (min-width:1100px) {
  .rk-ringkasan.rk-layar { --rk-g:var(--sp-4); --rk-m1:131px; --rk-m2:260px; --rk-m3:275px; /* tinggi minimum baris = isi terpendek yang masih terbaca (diukur) */
    display:grid; gap:var(--rk-g); grid-template-columns:repeat(12, minmax(0,1fr)); min-height:calc(var(--rk-m1) + var(--rk-m2) + var(--rk-m3) + 2 * var(--rk-g));
    grid-template-rows:minmax(min-content,120fr) minmax(var(--rk-m2),255fr) minmax(var(--rk-m3),260fr);
    grid-template-areas:"k1 k1 k1 k2 k2 k2 k3 k3 k3 k4 k4 k4" "tren tren tren tren tren tren tren tren viral viral viral viral"
      "peta peta peta peta peta lvl lvl lvl kredit kredit kredit kredit"; }
  .rk-ringkasan > .rk-kpi, .rk-ringkasan > .rk-utama { display:contents; }
  .rk-ringkasan .rk-kpi-butir { min-width:0; min-height:auto; }
  .rk-ringkasan .rk-kpi .rk-kepala > h2 > button.rk-judul-aksi { overflow:visible; } /* judul menyempit di depan pil lebar: panah › tidak dipotong */
  .rk-ringkasan .rk-kpi-butir:nth-child(1) { grid-area:k1; } .rk-ringkasan .rk-kpi-butir:nth-child(2) { grid-area:k2; }
  .rk-ringkasan .rk-kpi-butir:nth-child(3) { grid-area:k3; } .rk-ringkasan .rk-kpi-butir:nth-child(4) { grid-area:k4; }
  /* Akun tanpa hak tiket: dua kartu angka, masing-masing setengah lebar. */
  .rk-ringkasan .rk-kpi:not(:has(> :nth-child(3))) > .rk-kpi-butir:nth-child(1) { grid-area:1 / 1 / 2 / 7; }
  .rk-ringkasan .rk-kpi:not(:has(> :nth-child(3))) > .rk-kpi-butir:nth-child(2) { grid-area:1 / 7 / 2 / 13; }
  .rk-ringkasan .rk-utama > * { min-width:0; min-height:0; }
  .rk-ringkasan .rk-utama > #rk-grafik { grid-area:tren; } .rk-ringkasan .rk-utama > .rk-sebaran { grid-area:peta; }
  .rk-ringkasan .rk-utama > .rk-level { grid-area:lvl; } .rk-ringkasan .rk-utama > .rk-viral { grid-area:viral; } .rk-ringkasan .rk-utama > .rk-kuota { grid-area:kredit; }
  .rk-ringkasan .rk-utama:not(:has(> #rk-grafik)) > .rk-sebaran { grid-area:2 / 1 / 4 / 6; }
  /* Daftar Data Potensi Viral: baris yang tidak muat pindah ke kolom tersembunyi, jadi tidak ada baris yang terpotong setengah. */
  .rk-ringkasan .rk-viral-baris { flex-flow:column wrap; overflow:hidden; } .rk-ringkasan .rk-viral-baris li { width:100%; min-height:32px; align-items:center; }
  /* Topik dipilih: kartu rincian butuh baris tren lebih tinggi. */
  .rk-ringkasan.rk-layar:has(.rk-kendali) { --rk-m2:300px; grid-template-rows:minmax(min-content,120fr) minmax(var(--rk-m2),300fr) minmax(var(--rk-m3),215fr); }
}
/* Layar pendek (<=850px): jarak antarkartu 12px. */
@media (min-width:1100px) and (max-height:850px) { .rk-ringkasan.rk-layar { --rk-g:var(--sp-3); } }
/* Ponsel: judul dialog dan Tutup sebaris, pil periode di baris kedua rata kiri. */
@media (max-width:760px) { .rk-dialog-kepala { row-gap:var(--sp-2); } .rk-dialog-kepala h2 { flex:1 1 calc(100% - 110px); } .rk-dialog-kepala .rk-dialog-sejak { order:3; margin:0; } }
/* Tombol Tutup di semua dialog rincian kartu: kuning, teks gelap supaya kontrasnya cukup. */
.rk-dialog-kepala > form .fd-btn-outline { background:var(--c-sedang); border-color:var(--c-sedang); color:var(--c-ink); } .rk-dialog-kepala > form .fd-btn-outline:hover { background:#ca8a04; border-color:#ca8a04; color:var(--c-ink); }
</style>
