// Kartu Pemakaian kredit (Ringkasan dan tab Kredit) menyegarkan diri tanpa muat ulang: tiap 20 detik menanyakan tanda snapshot
// pemakaian (rute kredit.tanda, satu bacaan cache). Bila tanda berganti, yaitu setelah tiap siklus pengambilan, halaman yang sama
// diambil sekali dan hanya elemen [data-kredit-segar] yang ditukar. Tab yang tidak terlihat tidak bertanya.
// shortcut: seluruh halaman diambil untuk menukar satu kartu, sekali per snapshot; buat rute khusus kartu bila halamannya jadi terlalu berat.
(function () {
  if (!('fetch' in window) || !window.DOMParser) return;
  var SEL = '[data-kredit-segar][id]', sibuk = false;

  function ambil(url, jenis) {
    return fetch(url, { credentials: 'same-origin', headers: { Accept: jenis } });
  }

  function tandai(tanda) {
    [].forEach.call(document.querySelectorAll(SEL), function (e) { e.setAttribute('data-tanda', tanda); });
  }

  function periksa() {
    var el = document.querySelector(SEL);
    if (!el || document.hidden || sibuk) return;
    sibuk = true;
    ambil(el.getAttribute('data-kredit-segar'), 'application/json')
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || !d.tanda || d.tanda === el.getAttribute('data-tanda')) return;
        // Dicatat sebelum halaman diambil: satu percobaan per snapshot, juga bila gagal, supaya server yang sedang berat tidak ditanya terus.
        tandai(d.tanda);
        return ambil(location.href, 'text/html')
          .then(function (r) { return r.ok && new URL(r.url).pathname === location.pathname ? r.text() : null; })
          .then(function (html) {
            if (!html) return;
            var dok = new DOMParser().parseFromString(html, 'text/html');
            [].forEach.call(document.querySelectorAll(SEL), function (lama) {
              var baru = dok.getElementById(lama.id);
              if (baru) lama.replaceWith(document.importNode(baru, true));
            });
            tandai(d.tanda);
          });
      })
      .catch(function () {})
      .then(function () { sibuk = false; });
  }

  setInterval(periksa, 20000);
  document.addEventListener('visibilitychange', periksa);
})();
