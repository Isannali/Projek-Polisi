// Di ponsel: <details class="lipat-ponsel"> tertutup, daftar [data-batas-ponsel] dipotong 5 baris + tombol "Tampilkan semua".
// Tanpa JS semua tetap terbuka dan tampil.
(function () {
  var sempit = window.matchMedia('(max-width: 760px)');
  function atur() { [].forEach.call(document.querySelectorAll('details.lipat-ponsel'), function (d) { d.open = !sempit.matches || d.hasAttribute('data-buka'); }); }
  atur();
  (sempit.addEventListener ? sempit.addEventListener('change', atur) : sempit.addListener(atur));
  function potong() { [].forEach.call(document.querySelectorAll('[data-batas-ponsel]'), function (el) {
    if (el.nextElementSibling && el.nextElementSibling.classList.contains('lipat-ponsel-tombol')) return;
    var total = el.children.length;
    if (total <= 5) return;
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'lipat-ponsel-tombol';
    b.setAttribute('aria-expanded', 'false');
    b.textContent = 'Tampilkan semua (' + total + ')';
    b.addEventListener('click', function () {
      var buka = !el.classList.contains('terbuka');
      el.classList.toggle('terbuka', buka);
      b.setAttribute('aria-expanded', buka ? 'true' : 'false');
      b.textContent = buka ? 'Tampilkan lebih sedikit' : 'Tampilkan semua (' + total + ')';
    });
    el.after(b);
  }); }
  potong();
  // Isi diganti tanpa muat ulang (ganti-isi.js): terapkan lagi ke elemen baru.
  document.addEventListener('sas:isi-baru', function () { atur(); potong(); });
})();

// Panel Filter (<details class="fd-filter">): Escape menutup dan mengembalikan fokus ke tombol Filter.
// Combobox pilih-cari yang sedang terbuka menangani Escape-nya sendiri (preventDefault), jadi dilewati.
document.addEventListener('keydown', function (e) {
  if (e.key !== 'Escape' || e.defaultPrevented) return;
  var d = e.target.closest && e.target.closest('details.fd-filter[open], details.fd-abaikan[open]');
  if (!d) return;
  d.open = false;
  d.querySelector('summary').focus();
});

// Popover aksi kartu (<details class="fd-abaikan">): klik di luarnya menutup, jadi hanya satu yang terbuka dan tidak bertumpuk.
document.addEventListener('click', function (e) {
  [].forEach.call(document.querySelectorAll('details.fd-abaikan[open]'), function (d) { if (!d.contains(e.target)) d.open = false; });
});

// Tautan #id ke <details> (mis. "Cara poin dihitung" ke #aturan-poin) membukanya, juga saat halaman dibuka dengan hash.
(function () {
  function buka(hash) {
    var el = hash && hash.length > 1 ? document.getElementById(decodeURIComponent(hash.slice(1))) : null;
    if (el && el.tagName === 'DETAILS') el.open = true;
  }
  buka(location.hash);
  window.addEventListener('hashchange', function () { buka(location.hash); });
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href^="#"]');
    if (a) buka(a.getAttribute('href'));
  });
})();
