// Gulir tanpa batas untuk feed Topik dan daftar Data Sentimen (/alarm): saat tautan "Muat lebih banyak" ([data-muat-lagi]) mendekati layar, halaman
// berikutnya diambil di latar dan kartunya ditempel di bawah, tanpa memuat ulang dan tanpa lompat ke atas.
// Tanpa JavaScript tautan tetap berfungsi sebagai tautan biasa.
(function () {
  if (!('fetch' in window)) return;
  var feed = null;
  var memuat = false;
  var pengamat = null;

  function kartu(root) { return root.querySelectorAll('article.fd-topik'); }

  // Elemen bergulir terdekat (overflowY auto/scroll yang memang meluap), atau window.
  function wadahGulir(el) {
    for (var p = el.parentElement; p; p = p.parentElement) {
      var oy = getComputedStyle(p).overflowY;
      if ((oy === 'auto' || oy === 'scroll') && p.scrollHeight > p.clientHeight) return p;
    }
    return window;
  }

  function muat(tautan) {
    if (memuat) return;
    memuat = true;
    var label = tautan.textContent;
    tautan.textContent = 'Memuat…';
    tautan.setAttribute('aria-busy', 'true');
    var asal = feed;
    fetch(tautan.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        if (asal !== feed) return; // isi diganti (ganti-isi.js) selagi menunggu
        var dok = new DOMParser().parseFromString(html, 'text/html');
        var feedBaru = dok.querySelector('[data-feed]');
        if (!feedBaru) throw new Error('feed');
        var ada = kartu(feed);
        var semua = kartu(feedBaru);
        var kaki = feed.querySelector('.fd-foot');
        // Safari tak punya scroll anchoring: catat letak titik sisip agar isi yang sedang dibaca tidak terdorong.
        var wadah = wadahGulir(feed), ref = kaki || tautan, atasRef = ref.getBoundingClientRect().top;
        var atasLayar = wadah === window ? 0 : wadah.getBoundingClientRect().top;
        // Kartu baru disisipkan setelah kartu terakhir, di mana pun wadahnya (Antrean alert memakai daftar di dalam bagian).
        var akhir = ada[ada.length - 1];
        for (var i = ada.length; i < semua.length; i++) {
          var baru = document.importNode(semua[i], true);
          if (akhir) { akhir.after(baru); akhir = baru; } else feed.insertBefore(baru, kaki);
        }
        var kakiBaru = feedBaru.querySelector('.fd-foot');
        if (kaki && kakiBaru) kaki.replaceWith(document.importNode(kakiBaru, true));
        if (atasRef < atasLayar) {
          var refBaru = feed.querySelector('.fd-foot') || tautan;
          if (refBaru.isConnected) wadah.scrollBy({ top: refBaru.getBoundingClientRect().top - atasRef, behavior: 'instant' });
        }
        // Alamat ikut diperbarui supaya muat ulang dan tombol kembali menampilkan jumlah yang sama.
        history.replaceState(history.state, '', tautan.href);
        memuat = false;
        pasang();
      })
      .catch(function () {
        memuat = false;
        tautan.textContent = label;
        tautan.removeAttribute('aria-busy');
        // Gagal di latar: klik berikutnya memuat halaman biasa.
        tautan.dataset.gagal = '1';
        if (pengamat) pengamat.disconnect();
      });
  }

  function pasang() {
    var tautan = feed.querySelector('[data-muat-lagi]');
    if (pengamat) pengamat.disconnect();
    if (!tautan) return;
    tautan.addEventListener('click', function (e) {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || tautan.dataset.gagal) return;
      e.preventDefault();
      muat(tautan);
    });
    if ('IntersectionObserver' in window) {
      // Daftar yang punya gulir sendiri (Data Sentimen di layar lebar): rootMargin hanya memperluas viewport, jadi akarnya harus wadah itu.
      var akar = null;
      for (var p = tautan.parentElement; p; p = p.parentElement) {
        var oy = getComputedStyle(p).overflowY;
        if (oy === 'auto' || oy === 'scroll') { akar = p; break; }
      }
      pengamat = new IntersectionObserver(function (entri) {
        var ada = kartu(feed), akhir = ada[ada.length - 1];
        // Daftar yang masih terlipat di ponsel (lipat-ponsel.js) tidak dimuat otomatis; kartu terakhirnya tersembunyi.
        if (akhir && !akhir.getClientRects().length) return;
        // Tautan sudah terlewat di atas layar (pengguna menggulir ke rincian): memuat tak ada gunanya.
        if (entri.some(function (x) { return x.isIntersecting && x.boundingClientRect.top >= (x.rootBounds ? x.rootBounds.top : 0); })) muat(tautan);
      }, { root: akar, rootMargin: '0px 0px 600px 0px' });
      pengamat.observe(tautan);
    }
  }

  // Isi halaman bisa diganti tanpa muat ulang (ganti-isi.js): ambil [data-feed] yang baru dan pasang ulang.
  function mulai() {
    memuat = false;
    feed = document.querySelector('[data-feed]');
    if (pengamat) pengamat.disconnect();
    if (feed) pasang();
  }
  mulai();
  document.addEventListener('sas:isi-baru', mulai);
})();
