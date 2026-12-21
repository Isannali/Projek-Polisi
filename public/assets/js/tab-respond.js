// Tab bagian di detail respond. Tanpa JavaScript semua bagian tetap tampil berurutan.
(function () {
  var daftar = document.querySelector('[data-tk-tabs]');
  if (!daftar) return;
  var tombol = Array.prototype.slice.call(daftar.querySelectorAll('[role="tab"]'));
  function panelDari(el) { var p = el && el.closest('[data-panel]'); return p ? p.getAttribute('data-panel') : null; }
  function pilih(nama, fokus) {
    tombol.forEach(function (t) {
      var aktif = t.getAttribute('data-tab') === nama;
      t.setAttribute('aria-selected', aktif ? 'true' : 'false');
      t.tabIndex = aktif ? 0 : -1;
      var p = document.querySelector('[data-panel="' + t.getAttribute('data-tab') + '"]');
      if (p) p.hidden = !aktif;
      if (aktif && fokus) t.focus();
    });
  }
  function dariHash() {
    if (location.hash.length < 2) return null;
    return panelDari(document.getElementById(decodeURIComponent(location.hash.slice(1))));
  }
  // Urutan: tautan #bagian, galat formulir di dalam tab, lalu pilihan server.
  var awal = dariHash() || panelDari(document.querySelector('[data-panel] .tk-galat-bidang')) || daftar.getAttribute('data-tab-awal');
  if (!tombol.some(function (t) { return t.getAttribute('data-tab') === awal; })) awal = tombol[0].getAttribute('data-tab');
  daftar.hidden = false;
  pilih(awal, false);
  daftar.addEventListener('click', function (e) {
    var t = e.target.closest('[role="tab"]');
    if (t) pilih(t.getAttribute('data-tab'), false);
  });
  daftar.addEventListener('keydown', function (e) {
    var i = tombol.indexOf(document.activeElement);
    if (i < 0) return;
    var j = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : e.key === 'Home' ? 0 : e.key === 'End' ? tombol.length - 1 : null;
    if (j === null) return;
    e.preventDefault();
    pilih(tombol[(j + tombol.length) % tombol.length].getAttribute('data-tab'), true);
  });
  // Tautan ke bagian di tab lain (mis. "Catat hasil cek", "Unggah bukti penanganan"): buka tabnya dulu.
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href^="#"]');
    if (!a || a.getAttribute('href').length < 2) return;
    var nama = panelDari(document.getElementById(decodeURIComponent(a.getAttribute('href').slice(1))));
    if (nama) pilih(nama, false);
  });
  window.addEventListener('hashchange', function () { var nama = dariHash(); if (nama) pilih(nama, false); });
})();

// Dialog unggah bukti: satu dialog, modenya (respons/penyelesaian) ditentukan tombol pembuka.
(function () {
  var dlg = document.getElementById('tk-unggah-dialog');
  if (!dlg) return;
  var tahapInput = dlg.querySelector('[data-input-tahap]');
  function buka(tahap) {
    dlg.dataset.tahap = tahap;
    tahapInput.value = tahap;
    // Kolom milik mode lain dimatikan supaya tidak ikut terkirim atau diperiksa (radio tindakan required).
    dlg.querySelectorAll('[data-matikan]').forEach(function (el) { el.disabled = el.getAttribute('data-untuk') !== tahap; });
    if (!dlg.open) dlg.showModal();
  }
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-buka-unggah]');
    if (t) { buka(t.getAttribute('data-buka-unggah')); return; }
    if (e.target.closest && e.target.closest('a[href="#tk-unggah"]')) { buka(dlg.dataset.berikut); return; }
    if (e.target.closest && e.target.closest('[data-tutup-unggah]')) dlg.close();
  });
  var contoh = dlg.querySelectorAll('.tk-contoh-pil');
  Array.prototype.forEach.call(contoh, function (b) {
    b.addEventListener('click', function () {
      var ta = document.getElementById('bukti-komentar');
      ta.value = b.getAttribute('data-teks');
      ta.focus();
    });
  });
  var awal = dlg.dataset.buka;
  if (awal === 'respons' || awal === 'penyelesaian') {
    var tab = document.getElementById('tk-tab-bukti');
    if (tab) tab.click();
    buka(awal);
  } else if (location.hash === '#tk-unggah') {
    buka(dlg.dataset.berikut);
  }
})();

// Konfirmasi hapus foto bukti: satu dialog, tujuan hapusnya diisi tombol "Hapus foto" di menu ⋯.
(function () {
  var dlg = document.getElementById('tk-hapus-dialog');
  if (!dlg) return;
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-hapus-bukti]');
    if (t) {
      dlg.querySelector('form').action = t.getAttribute('data-hapus-bukti');
      dlg.querySelector('[data-hapus-tahap]').textContent = t.getAttribute('data-tahap-hapus');
      var menu = t.closest('details'); if (menu) menu.open = false;
      dlg.showModal();
    } else if (e.target.closest && e.target.closest('[data-tutup-hapus]')) dlg.close();
  });
})();
