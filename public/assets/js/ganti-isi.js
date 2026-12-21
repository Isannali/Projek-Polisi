// Ganti filter, urutan, dan pencarian tanpa memuat ulang halaman: isi <main id="konten"> diambil di latar lalu ditukar,
// selama menunggu kartu isi jadi kerangka berkilau (gaya-c.css, lewat #konten[aria-busy]) dan gulir tidak lompat. Tanpa JavaScript semua tetap tautan dan formulir biasa.
(function () {
  if (!('fetch' in window) || !window.DOMParser || !window.URL || !history.pushState) return;
  var cache = new Map(), berjalan = 0, giliran = 0, terakhir = location.pathname + location.search, fokusAwal = null;

  function utama() { return document.getElementById('konten'); }
  function halamanIni(u) { return u.origin === location.origin && u.pathname === location.pathname; }

  // Janji hasil {html} atau null (gagal / dialihkan ke halaman lain); disimpan 30 dtk agar klik setelah pointerenter instan.
  function ambil(url, prefetch) {
    var ada = cache.get(url);
    if (ada) return ada;
    if (prefetch && berjalan >= 3) return null;
    berjalan++;
    var p = fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
      .then(function (r) {
        if (!r.ok || new URL(r.url).pathname !== location.pathname) return null;
        return r.text();
      })
      .catch(function () { return null; })
      .then(function (h) { berjalan--; if (!h) cache.delete(url); return h; });
    cache.set(url, p);
    setTimeout(function () { if (cache.get(url) === p) cache.delete(url); }, 30000);
    return p;
  }

  // Simpul anak <main> sesudah panel notifikasi (akhir partials.kepala-c); null bila tidak ada, lalu halaman dimuat biasa.
  function setelahKepala(m) {
    var n = m.querySelector(':scope > #panel-notifikasi'), hasil = [];
    if (!n) return null;
    while ((n = n.nextSibling)) hasil.push(n);
    return hasil;
  }

  // Elemen bergulir terdekat dari el ke atas (termasuk el), atau window: di tablet dan desktop yang bergulir .app-main atau #konten.
  function wadahGulir(el) {
    for (var p = el; p; p = p.parentElement) {
      var oy = getComputedStyle(p).overflowY;
      if ((oy === 'auto' || oy === 'scroll') && p.scrollHeight > p.clientHeight) return p;
    }
    return window;
  }

  function tukar(html, url, dorong, tetap) {
    var dok = new DOMParser().parseFromString(html, 'text/html');
    var baru = dok.getElementById('konten'), lama = utama();
    if (!baru || !lama) return false;
    // Kepala halaman (banner, lonceng, panel notifikasi) tidak ditukar: pendengarnya dipasang sekali oleh notifikasi-badge.js.
    var isiLama = setelahKepala(lama), isiBaru = setelahKepala(baru);
    if (!isiLama || !isiBaru) return false;
    // Fokus dicatat saat diklik (ganti): selama menunggu, kartu jadi kerangka dan elemen di dalamnya kehilangan fokus.
    var fokus = fokusAwal && fokusAwal.isConnected ? fokusAwal : document.activeElement, kunci = fokus && lama.contains(fokus) && (fokus.id || fokus.getAttribute('href'));
    var wadah = wadahGulir(lama), y = wadah === window ? window.scrollY : wadah.scrollTop;
    // Pindah halaman: catat letak tombol halaman di layar; sesudah ditukar digulir agar tetap di tempat yang sama (tinggi daftar tiap halaman berbeda).
    var pager = tetap && lama.querySelector(PAGER), atasPager = pager ? pager.getBoundingClientRect().top : null;
    isiLama.forEach(function (n) { n.remove(); });
    var tempel = isiBaru.map(function (n) { return lama.appendChild(document.importNode(n, true)); });
    // Pindah halaman: tanpa animasi masuk (senlert-masuk menggeser isi 10px), supaya letak tombol halaman terukur di posisi akhirnya.
    if (tetap) tempel.forEach(function (n) { if (n.nodeType === 1) n.style.animation = 'none'; });
    // Kontrol di kepala bertanda data-ganti-ikut (mis. periode Ringkasan) ditukar juga, supaya label dan tautannya mengikuti jawaban.
    var ikutBaru = baru.querySelectorAll(IKUT);
    [].forEach.call(lama.querySelectorAll(IKUT), function (e, i) {
      if (!ikutBaru[i]) return;
      var g = document.importNode(ikutBaru[i], true);
      e.replaceWith(g);
      if (e.contains(fokus)) { kunci = null; (g.querySelector('summary, a, button, input') || g).focus({ preventScroll: true }); }
    });
    // Skrip inline dalam isi baru tidak jalan sendiri saat disisipkan; skrip luar (mis. muat-lagi.js) memasang ulang lewat sas:isi-baru.
    tempel.forEach(function (n) {
      if (n.nodeType !== 1) return;
      [].forEach.call(n.matches('script:not([src])') ? [n] : n.querySelectorAll('script:not([src])'), jalankan);
    });
    function jalankan(s) {
      var b = document.createElement('script');
      [].forEach.call(s.attributes, function (a) { b.setAttribute(a.name, a.value); });
      b.text = s.text;
      s.replaceWith(b);
    }
    document.title = dok.title;
    if (dorong) history.pushState({ ganti: 1 }, '', url);
    terakhir = location.pathname + location.search;
    cache.clear();
    // Gulir tetap; bila hasil kini di atas layar (tertutup bilah lekat), geser agar hasil mulai tepat di bawah bilah. Pindah halaman (tetap) tidak digeser: pengguna sedang di tombol halaman.
    if (wadah === window) window.scrollTo(0, y); else wadah.scrollTop = y;
    pager = atasPager !== null && lama.querySelector(PAGER);
    if (pager) {
      // Yang bergulir: .app-main di tablet dan desktop, jendela di ponsel.
      var wadah = lama.closest('.app-main');
      (wadah && wadah.scrollHeight > wadah.clientHeight && getComputedStyle(wadah).overflowY !== 'visible' ? wadah : window).scrollBy({ top: pager.getBoundingClientRect().top - atasPager, behavior: 'instant' });
    }
    var alat = lama.querySelector('.fd-toolbar'), hasil = lama.querySelector('.fd-hasil');
    if (!tetap && alat && hasil && getComputedStyle(alat).position === 'sticky') {
      var lebih = hasil.getBoundingClientRect().top - alat.getBoundingClientRect().bottom - 8;
      if (lebih < 0) (wadah === window ? window : wadah).scrollBy(0, lebih);
    }
    // Tautan ber-#jangkar: sesudah isi ditukar, gulir ke tujuannya seperti saat halaman dimuat biasa.
    var jangkar = dorong && new URL(url, location.href).hash, tuju = jangkar && document.getElementById(decodeURIComponent(jangkar.slice(1)));
    if (tuju) tuju.scrollIntoView();
    if (kunci) {
      var sama = [].filter.call(lama.querySelectorAll('[id],[href]'), function (e) { return e.id === kunci || e.getAttribute('href') === kunci; })[0];
      if (sama) sama.focus({ preventScroll: true });
    }
    document.dispatchEvent(new CustomEvent('sas:isi-baru'));
    return true;
  }

  function ganti(url, dorong, tetap) {
    var u = new URL(url, location.href), no = ++giliran, m = utama();
    // Halaman berpenanda data-muat-penuh (isinya digambar skrip sekali jalan di luar <main>, jadi kosong bila hanya ditukar) dimuat ulang biasa. Kini tidak ada pemakainya: Peta dan Ringkasan memasang ulang petanya lewat sas:isi-baru.
    if (!m || !halamanIni(u) || m.querySelector('[data-muat-penuh]')) { location.assign(u.href); return; }
    fokusAwal = document.activeElement;
    m.setAttribute('aria-busy', 'true');
    var p = ambil(u.href);
    p.then(function (html) {
      if (no !== giliran) return;
      m.removeAttribute('aria-busy');
      if (!html || !tukar(html, u.href, dorong, tetap)) location.assign(u.href);
    });
  }
  window.gantiIsi = function (url) { ganti(url, true); };

  function tautanFilter(a) {
    if (!a || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-muat-lagi')) return null;
    var u = new URL(a.href, location.href);
    // Tautan ber-#jangkar ikut ditukar hanya bila kuerinya berbeda (mis. memilih kartu: ?id=…#ews-detail); #jangkar saja tetap gulir biasa.
    return halamanIni(u) && (u.hash === '' || u.search !== location.search) ? u : null;
  }
  var SEL = '.fd-pill-row a, .fd-toolbar a, .fd-saran a, .fd-hasil a, .ant-pager a';
  // Kontrol di kepala halaman (di luar bagian yang ditukar): tautan dan formulirnya ikut mengganti isi, lalu kontrolnya sendiri ditukar.
  // Tidak diambil lebih awal saat disentuh: halamannya (Ringkasan) berat, tiga pilihan sekaligus membebani server.
  var IKUT = '[data-ganti-ikut]';
  // Tautan lain yang menyaring halaman yang sama (tab status, rail, remah topik, tombol di kartu kosong, tombol halaman, kartu yang dibuka di Antrean masuk
  // dan Aduan, pil tingkat Peta, baris Prioritas dan grafik di Ringkasan): ikut ditukar saat diklik, tanpa diambil lebih awal.
  var PAGER = '.ant-pager, .senlert-pagination, .master-pagination';
  var KLIK = SEL + ', .tab-halaman a, .fd-tautan-kartu, .pt-layar .fd-pills a, .rk-ringkasan a, .rk-ringkasan ~ .rk-dialog a, .fd-rail-card a, .fd-crumb a, .fd-foot a, .fd-kosong a, .page-hint a, .senlert-pagination a, .master-pagination a, ' + IKUT + ' a';

  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest(KLIK), u = tautanFilter(a);
    if (!u) return;
    e.preventDefault();
    ganti(u.href, true, !!a.closest(PAGER));
  });

  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f.closest || !f.closest('.fd-toolbar, .ant-pager, ' + IKUT) || (f.method || 'get').toLowerCase() !== 'get') return;
    var u = new URL(f.action, location.href);
    if (!halamanIni(u)) return;
    e.preventDefault();
    u.search = new URLSearchParams(new FormData(f)).toString();
    ganti(u.href, true, !!f.closest('.ant-pager'));
  });

  // Mulai ambil lebih awal saat penunjuk/jari/fokus mendekati tautan; hasilnya dipakai klik berikutnya.
  ['pointerenter', 'touchstart', 'focusin'].forEach(function (nama) {
    document.addEventListener(nama, function (e) {
      var a = e.target.closest && e.target.closest(SEL), u = tautanFilter(a);
      if (u && u.href !== location.href && !a.closest('.fd-pills-level')) ambil(u.href, true);
    }, { capture: true, passive: true });
  });

  window.addEventListener('popstate', function (e) {
    // Perubahan #hash saja tidak perlu mengambil ulang.
    if (location.pathname + location.search !== terakhir && (e.state && e.state.ganti || halamanIni(new URL(location.href)))) ganti(location.href, false);
  });
  history.replaceState({ ganti: 1 }, '');
})();
