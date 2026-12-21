// Ambil data sekarang: pilih satu putaran (kirim form ke Scrap now) atau ambil cepat berbatas waktu (pantau tiap 4 detik, berhenti). Sesi disimpan di server, jadi muat ulang melanjutkan;
// hasil yang sudah ditutup atau lama tetap bisa dibuka lagi lewat "Lihat hasil terakhir". Chip platform menyaring daftar postingan.
(function () {
  var KUNCI_TUTUP = 'sas.ambilCepat.tutup'; // `mulai` sesi selesai yang sudah ditutup pengguna
  var lepas = null;

  function pasang() {
    if (lepas) lepas();
    lepas = null;
    var $ = function (id) { return document.getElementById(id); };
    var kotak = $('abk-hasil'), setup = $('abk-setup');
    if (!kotak) return;
    // Halaman yang hanya punya kotak hasil (Mention base): formulirnya milik halaman itu sendiri, jadi setup diganti elemen lepas yang tidak tampil.
    if (!setup) setup = document.createElement('form');

    var csrf = document.querySelector('[name=_token]').value;
    var jam = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: kotak.dataset.zona });
    var data = null, aktif = false, sibuk = false, mati = false, giliran = 0, gagal = 0, akhir = 0, daftarLama = '', galatHenti = '', pilihan = null, level = null, urut = 'terbaru', batas = 10, memuatLagi = false, pengamat = null, terakhir = null;
    var tPoll, tDetik;

    var waktu = function (iso) { return jam.format(new Date(iso)).replace(':', '.') + ' ' + kotak.dataset.zonaLabel; };
    var tulis = function (el, teks) { if (!el) return; el.textContent = teks || ''; el.hidden = !teks; };
    var baca = function () { try { return localStorage.getItem(KUNCI_TUTUP); } catch (e) { return null; } };
    var simpan = function (v) { try { localStorage.setItem(KUNCI_TUTUP, v); } catch (e) {} };

    function pesanGalat(kode, d) {
      if (kode === 401 || kode === 419) return 'Sesi Anda berakhir. Muat ulang halaman, lalu coba lagi.';
      if (kode === 403) return 'Peran Anda tidak boleh menjalankan Ambil data sekarang.';
      if (kode === 409 && d && d.pesan) return d.pesan;
      if (kode === 422 && d && d.errors && (d.errors.menit || d.errors.kata)) return (d.errors.menit || d.errors.kata)[0];
      if (kode === 429) return 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.';
      return 'Server tidak menjawab dengan benar. Coba lagi.';
    }

    function minta(url, isi) {
      var opsi = { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } };
      if (isi) { opsi.method = 'POST'; opsi.body = isi; }
      return fetch(url, opsi).then(function (r) {
        return r.json().catch(function () { return null; }).then(function (d) {
          if (r.ok && d && d.status) return d;
          var e = new Error(pesanGalat(r.status, d));
          e.kode = r.status;
          throw e;
        });
      }, function () { throw new Error('Server belum menjawab. Bila pengambilan sudah berjalan, hasilnya tetap muncul di bawah.'); });
    }

    function kunciTombol() {
      if ($('abk-mulai')) $('abk-mulai').disabled = sibuk;
      $('abk-henti').disabled = sibuk;
    }

    function hentikanWaktu() { clearTimeout(tPoll); clearInterval(tDetik); }

    function detik() {
      var sisa = Math.max(0, Math.round((akhir - Date.now()) / 1000)), total = data.putaran ? data.total_detik : data.menit * 60;
      // Sekali ambil: lamanya perkiraan dari siklus sebelumnya, jadi bilah tidak penuh sebelum server melapor selesai.
      var persen = Math.min(data.putaran ? 95 : 100, Math.max(0, Math.round((total - sisa) / total * 100)));
      var lama = Math.floor(sisa / 60) + ' menit ' + (sisa % 60) + ' detik';
      $('abk-sisa').textContent = !data.putaran ? 'Sisa ' + lama : (sisa ? 'Perkiraan sisa ' + lama : 'Lebih lama dari perkiraan, masih mengambil…');
      $('abk-bar').setAttribute('aria-valuenow', persen);
      $('abk-bar').firstElementChild.style.width = persen + '%';
    }

    function el(tag, kelas, teks) {
      var e = document.createElement(tag);
      if (kelas) e.className = kelas;
      if (teks) e.textContent = teks;
      return e;
    }

    function logo(platform, alt, ukuran) {
      var img = el('img');
      img.src = '/assets/img/platforms/' + encodeURIComponent({ facebook_group: 'facebook', media_online: 'newspaper' }[platform] || platform) + '.svg';
      img.alt = alt;
      img.width = img.height = ukuran;
      return img;
    }

    function chipFilter(p, kunci, aktifKode, isi) {
      var chip = el('button', 'abk-chip');
      chip.type = 'button';
      chip.dataset[kunci] = p[kunci];
      chip.setAttribute('aria-pressed', String(p[kunci] === (aktifKode || '')));
      isi(chip);
      return chip;
    }

    function lepasPengamat() { if (pengamat) pengamat.disconnect(); pengamat = null; }

    // Satu langkah muat lagi: tambah 10 dan ambil ulang, sekali pada satu waktu.
    function muatLagi() {
      if (memuatLagi || !data || !data.ada_lagi) return;
      memuatLagi = true;
      batas += 10;
      periksa();
    }

    function daftar() {
      // Tanda memuat lagi selesai: jawaban baru sudah tiba.
      memuatLagi = false;
      // Digambar ulang hanya bila berubah, supaya fokus pada tautan tidak hilang tiap 4 detik.
      var tanda = JSON.stringify([data.per_platform, data.per_level, data.jumlah_platform_semua, data.jumlah_level_semua, data.terbaru, data.total_tersaring, data.ada_lagi, pilihan, level, urut, batas]);
      if (tanda === daftarLama) return;
      daftarLama = tanda;
      lepasPengamat();
      var fokus = document.activeElement, kode = fokus && fokus.classList.contains('abk-chip') ? fokus.dataset.platform : null;
      var kodeLevel = fokus && fokus.classList.contains('abk-chip') ? fokus.dataset.level : null;
      var kodeUrut = fokus && fokus.classList.contains('abk-chip') ? fokus.dataset.urut : null;
      // Chip "Semua" (data-platform kosong) mengembalikan daftar ke semua platform; urutannya tetap dan semua platform selalu ada.
      var semua = { platform: '', label: 'Semua', jumlah: data.jumlah_platform_semua };
      $('abk-chips').replaceChildren.apply($('abk-chips'), [semua].concat(data.per_platform).map(function (p) {
        var chip = chipFilter(p, 'platform', pilihan, function (c) {
          if (p.platform) c.append(logo(p.platform, p.label, 14), String(p.jumlah));
          else c.append('Semua ', String(p.jumlah));
        });
        chip.title = p.platform ? 'Tampilkan postingan ' + p.label : 'Tampilkan semua platform';
        return chip;
      }));
      var semuaLevel = { level: '', label: 'Semua level', jumlah: data.jumlah_level_semua };
      $('abk-level').replaceChildren.apply($('abk-level'), [semuaLevel].concat(data.per_level).map(function (l) {
        var chip = chipFilter(l, 'level', level, function (c) {
          if (l.level) { var t = el('span', 'abk-titik'); t.style.background = l.warna; t.setAttribute('aria-hidden', 'true'); c.append(t, l.label + ' ' + l.jumlah); }
          else c.append('Semua level ' + l.jumlah);
        });
        chip.title = l.level ? 'Tampilkan postingan level ' + l.label : 'Tampilkan semua level';
        return chip;
      }));
      Array.prototype.forEach.call($('abk-urut').children, function (c) { c.setAttribute('aria-pressed', String(c.dataset.urut === urut)); });
      if (kode !== null) { var f = $('abk-chips').querySelector('[data-platform="' + kode + '"]'); if (f) f.focus(); }
      if (kodeLevel !== null) { var fl = $('abk-level').querySelector('[data-level="' + kodeLevel + '"]'); if (fl) fl.focus(); }
      if (kodeUrut !== null) { var fu = $('abk-urut').querySelector('[data-urut="' + kodeUrut + '"]'); if (fu) fu.focus(); }
      var sel = data.per_platform.filter(function (p) { return p.platform === pilihan; })[0], lv = data.per_level.filter(function (l) { return l.level === level; })[0];
      var nama = [sel && sel.label, lv && 'level ' + lv.label].filter(Boolean).join(', ');
      $('abk-daftar-ket').textContent = nama ? nama + ': ' + data.terbaru.length + ' dari ' + data.total_tersaring + ' postingan'
        : (urut === 'terlama' ? 'Postingan terlama' : 'Postingan terbaru') + (data.ada_lagi ? ' · menampilkan ' + data.terbaru.length + ' dari ' + data.total_tersaring : '');
      $('abk-daftar').replaceChildren.apply($('abk-daftar'), data.terbaru.map(function (p) {
        var li = el('li'), isi = el('div', 'abk-p'), meta = el('span', 'abk-meta');
        if (p.wilayah) meta.append(el('span', 'abk-tag', p.wilayah));
        meta.append(el('span', '', p.waktu_teks));
        isi.append(el('b', '', p.platform_label), el('span', 'abk-cuplik', p.teks), meta);
        li.append(logo(p.platform, '', 20), isi);
        if (p.tautan && p.tautan.charAt(0) === '/') {
          var a = el('a', '', 'Buka →');
          a.href = p.tautan;
          li.append(a);
        }
        return li;
      }));
      if (!data.terbaru.length && data.jumlah > 0) $('abk-daftar').append(el('li', 'abk-kosong-saring', 'Tidak ada postingan untuk saringan ini.'));
      if (data.ada_lagi) {
        var li = el('li', 'abk-lagi-baris'), tombol = el('button', 'fd-btn-outline', 'Muat lebih banyak');
        tombol.type = 'button';
        tombol.id = 'abk-muat-lagi';
        tombol.addEventListener('click', muatLagi);
        li.append(tombol);
        $('abk-daftar').append(li);
        if ('IntersectionObserver' in window) {
          // Daftar sendiri yang bergulir (tinggi dibatasi), jadi akarnya daftar itu.
          pengamat = new IntersectionObserver(function (h) { if (h[0].isIntersecting) muatLagi(); }, { root: $('abk-daftar'), rootMargin: '0px 0px 120px 0px' });
          pengamat.observe(tombol);
        }
      }
    }

    // Saringan atau urutan berubah, atau sesi baru: daftar mulai lagi dari 10 postingan.
    function setelFilter(p, l, u) {
      pilihan = p; level = l; urut = u; batas = 10; daftarLama = '';
      periksa();
    }

    function tampilTerakhir(d) {
      terakhir = d && d.status !== 'tidak_ada' ? d : null;
      tulis($('abk-terakhir'), terakhir ? 'Lihat hasil terakhir · mulai ' + waktu(terakhir.mulai) + ' · ' + terakhir.jumlah + ' postingan' : '');
    }

    // Penanda "Pengambilan data" di sidebar digambar server saat halaman dimuat; ambil data mulai dan selesai tanpa muat ulang, jadi disamakan di sini.
    var titik, baris, asal;
    function bacaSisi() {
      titik = document.querySelector('.pg-jam-tombol .pg-titik');
      baris = document.querySelector('.pg-jam-baris');
      asal = titik && baris && [titik.className, baris.textContent];
    }
    bacaSisi();
    function sisi(jalan) {
      if (!asal) return;
      titik.className = jalan ? 'pg-titik jalan' : asal[0];
      baris.textContent = jalan ? 'Sedang mengambil…' : asal[1];
    }
    // Ambil data selesai tanpa muat ulang: tampilan awal bisa saja "Sedang mengambil…" (halaman dibuka saat berjalan), jadi penanda
    // diambil ulang dari server. Hanya isinya yang diganti; pendengar popover terpasang pada elemennya.
    function segarkanSisi() {
      fetch(location.href, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (html) {
        if (mati || aktif || !html) return;
        var baru = new DOMParser().parseFromString(html, 'text/html');
        ['.pg-jam-tombol', '#pg-jam'].forEach(function (s) {
          var lama = document.querySelector(s), ganti = baru.querySelector(s);
          if (lama && ganti) lama.innerHTML = ganti.innerHTML;
        });
        bacaSisi();
      }).catch(function () {});
    }

    function sembunyikan() {
      hentikanWaktu();
      if (aktif) segarkanSisi();
      sisi(false);
      aktif = false;
      data = null;
      kotak.hidden = true;
      pilihan = null; level = null; urut = 'terbaru'; batas = 10; memuatLagi = false; lepasPengamat();
      setup.hidden = false; // tanpa tombol pembuka, formulir harus kembali sendiri
      kunciTombol();
    }

    function tampilkan(d, paksa) {
      if (data && data.putaran && !d.putaran) {
        // Sekali ambil tidak lagi dilaporkan server (permintaannya kedaluwarsa): jawaban kembali ke sesi ambil cepat lama, yang bukan hasil putaran ini.
        if (d.status !== 'berjalan' && d.status !== 'memproses') { sembunyikan(); tampilTerakhir(d); return; }
        // Digantikan ambil cepat yang baru dimulai (tab atau admin lain): kotak beralih ke sesi itu.
        data = null;
        daftarLama = '';
      }
      if (d.status === 'tidak_ada') { sembunyikan(); tampilTerakhir(null); return; }
      var jalan = d.status === 'berjalan', baruAktif = jalan || d.status === 'memproses';
      // Sesi selesai tidak muncul sendiri bila sudah ditutup atau lewat lebih dari 1 jam.
      if (!baruAktif && kotak.hidden && !paksa && (baca() === d.mulai || Date.now() - Date.parse(d.batas) > 3600000)) { tampilTerakhir(d); return; }
      tampilTerakhir(null);
      var lama = data && data.status, fokus = document.activeElement;
      if (lama !== d.status) galatHenti = '';
      if (aktif && !baruAktif) segarkanSisi();
      data = d;
      aktif = baruAktif;
      // Selama pengambilan berjalan form disembunyikan; Mulai lagi atau Tutup membukanya lagi.
      if (aktif) setup.hidden = true;
      hentikanWaktu();
      kotak.hidden = false;
      kotak.className = 'fd-card is-' + d.status;
      var nama = { berjalan: 'Berjalan', memproses: 'Memproses', selesai: 'Selesai', gagal: 'Gagal' }[d.status];
      $('abk-pil').textContent = nama;
      $('abk-ket').textContent = d.putaran ? 'Sekali ambil ' + (d.kata ? 'untuk "' + d.kata + '"' : '(satu putaran)') + ' · mulai ' + waktu(d.mulai)
        + (d.status === 'selesai' ? ' · selesai ' + waktu(d.batas) : '') + (d.duplikat ? ' · ' + d.duplikat + ' duplikat dilewati' : '')
        : 'Selama ' + d.menit + ' menit' + (d.kata ? ' untuk "' + d.kata + '"' : '') + ' · mulai ' + waktu(d.mulai) + (jalan ? ' · selesai ' + waktu(d.batas) : '')
        + (d.status === 'memproses' ? ' · hasil masih disimpan, mohon tunggu' : '');
      $('abk-cat').hidden = d.putaran;
      sisi(aktif);
      tulis($('abk-pesan'), d.pesan || (d.status === 'gagal' ? 'Pengambilan data gagal.' : galatHenti));
      $('abk-henti').hidden = !jalan || d.putaran;
      $('abk-muat').hidden = aktif || !d.jumlah;
      $('abk-lagi').hidden = $('abk-tutup').hidden = aktif;
      $('abk-progres').hidden = !jalan;
      $('abk-n').textContent = d.jumlah;
      $('abk-data').hidden = !d.jumlah;
      tulis($('abk-rangkum'), d.rangkum); // hanya hasil Specific
      $('abk-kosong').hidden = !!d.jumlah || d.status === 'gagal';
      $('abk-spin').hidden = !aktif;
      $('abk-kosong-teks').textContent = jalan ? 'Mengambil data… hasil muncul di sini.' : (aktif ? 'Hasil masih disimpan…' : 'Tidak ada postingan baru.');
      daftar();
      kunciTombol();
      if (lama !== d.status) $('abk-umum').textContent = 'Ambil data: ' + nama + (aktif ? '' : ', ' + d.jumlah + ' postingan masuk');
      if (fokus === $('abk-henti') && !jalan) (aktif ? $('abk-lipat') : $('abk-lagi')).focus();
      if (jalan) {
        akhir = Date.now() + d.sisa_detik * 1000;
        detik();
        tDetik = setInterval(detik, 1000);
      }
      if (aktif) tPoll = setTimeout(periksa, 4000);
    }

    function periksa() {
      clearTimeout(tPoll);
      var no = ++giliran;
      var q = new URLSearchParams({ urut: urut, batas: batas });
      if (pilihan) q.set('platform', pilihan);
      if (level) q.set('level', level);
      minta(kotak.dataset.statusUrl + '?' + q.toString()).then(function (d) {
        if (mati || no !== giliran) return;
        gagal = 0;
        tampilkan(d);
      }, function (e) {
        if (mati || no !== giliran) return;
        if (memuatLagi) { memuatLagi = false; batas = Math.max(10, batas - 10); }
        if (e.kode === 401 || e.kode === 419 || e.kode === 403) {
          clearInterval(tDetik);
          tulis($('abk-pesan'), e.message);
          return;
        }
        // Gangguan sesaat: coba lagi. Saat halaman baru dibuka dan belum tahu ada sesi, cukup 3 kali.
        if (++gagal >= 3) tulis($('abk-pesan'), 'Belum bisa memeriksa status. Mencoba lagi…');
        if (aktif || gagal < 3) tPoll = setTimeout(periksa, 4000);
      });
    }

    function kirim(url, isi, berhasil, gagalKirim) {
      if (sibuk) return;
      sibuk = true;
      kunciTombol();
      giliran++; // jawaban status yang masih di jalan sudah usang
      clearTimeout(tPoll);
      minta(url, isi).then(function (d) {
        sibuk = false;
        if (mati) return;
        kunciTombol();
        berhasil(d);
      }, function (e) {
        sibuk = false;
        if (mati) return;
        kunciTombol();
        gagalKirim(e);
        // Bisa jadi server sudah memproses, atau sesi lain sedang berjalan. Sesi kedaluwarsa: tunggu muat ulang.
        if (e.kode !== 401 && e.kode !== 419) periksa();
      });
    }

    function buka() {
      setup.hidden = false;
      tulis($('abk-galat'), '');
      var pilih = (setup.querySelector('input[type=radio]:checked') || document.querySelector('#abk-mention input[type=radio]:checked'));
      if (pilih) pilih.focus();
    }

    // Specific (hanya Super Admin dan Owner): satu frasa, sekali ambil atau terus selama 5/10/15 menit. Kolomnya dimatikan
    // di General supaya frasa lama tidak ikut terkirim dan `required` tidak menahan form.
    // Tautan selalu sekali ambil, jadi pilihan cara disembunyikan. Mengembalikan kolom isian yang perlu difokus.
    function jenis() {
      var khusus = $('abk-khusus');
      if (!khusus) return null;
      var nilai = setup.elements.jenis.value, tautan = nilai === 'tautan';
      khusus.hidden = $('abk-kata').disabled = nilai !== 'specific';
      $('abk-tautan').hidden = $('abk-tautan-isi').disabled = !tautan;
      $('abk-ket-umum').hidden = nilai !== 'general';
      $('abk-cara').hidden = tautan;
      return nilai === 'specific' ? $('abk-kata') : (tautan ? $('abk-tautan-isi') : null);
    }
    jenis(); // browser bisa memulihkan pilihan radio setelah muat ulang
    setup.addEventListener('change', function (e) { var isian = e.target.name === 'jenis' && jenis(); if (isian) isian.focus(); });

    setup.addEventListener('submit', function (e) {
      e.preventDefault();
      tulis($('abk-galat'), '');
      if (setup.elements.menit.value === 'putaran' || (setup.elements.jenis && setup.elements.jenis.value === 'tautan')) {
        $('abk-mulai').disabled = true;
        setup.action = setup.dataset.putaranUrl;
        HTMLFormElement.prototype.submit.call(setup); // satu putaran penuh: halaman dimuat ulang, lalu kotak hasil memantau dan menyimpan hasilnya
        return;
      }
      kirim(setup.action, new FormData(setup), function (d) {
        setup.hidden = true;
        data = null;
        daftarLama = '';
        pilihan = null; level = null; urut = 'terbaru'; batas = 10;
        tampilkan(d);
        if (!$('abk-henti').hidden) $('abk-henti').focus();
      }, function (err) { tulis($('abk-galat'), err.message); });
    });
    $('abk-henti').addEventListener('click', function () {
      galatHenti = '';
      kirim(kotak.dataset.berhentiUrl, new FormData(), function (d) {
        tampilkan(d);
        if (d.status !== 'berjalan') $(aktif ? 'abk-lipat' : 'abk-lagi').focus();
      }, function (err) { galatHenti = err.message; tulis($('abk-pesan'), galatHenti); });
    });
    $('abk-terakhir').addEventListener('click', function () {
      var d = terakhir;
      if (!d) return;
      simpan('');
      setup.hidden = true;
      data = null;
      daftarLama = '';
      pilihan = null; level = null; urut = 'terbaru'; batas = 10;
      tampilkan(d, true);
    });
    $('abk-chips').addEventListener('click', function (e) {
      var c = e.target.closest('.abk-chip');
      if (!c) return;
      setelFilter(!c.dataset.platform || pilihan === c.dataset.platform ? null : c.dataset.platform, level, urut);
    });
    $('abk-level').addEventListener('click', function (e) {
      var c = e.target.closest('.abk-chip');
      if (c) setelFilter(pilihan, !c.dataset.level || level === c.dataset.level ? null : c.dataset.level, urut);
    });
    $('abk-urut').addEventListener('click', function (e) {
      var c = e.target.closest('.abk-chip');
      if (c) setelFilter(pilihan, level, c.dataset.urut);
    });
    $('abk-muat').addEventListener('click', function () { location.href = '/topik'; });
    $('abk-lagi').addEventListener('click', buka);
    $('abk-tutup').addEventListener('click', function () {
      if (data) { simpan(data.mulai); tampilTerakhir(data); }
      sembunyikan();
      buka();
    });
    $('abk-lipat').addEventListener('click', function () {
      var terbuka = this.getAttribute('aria-expanded') === 'true';
      this.setAttribute('aria-expanded', String(!terbuka));
      this.setAttribute('aria-label', terbuka ? 'Bentangkan hasil' : 'Ciutkan hasil');
      $('abk-isi').hidden = terbuka;
    });

    lepas = function () { mati = true; hentikanWaktu(); lepasPengamat(); sisi(false); };
    periksa();
  }

  pasang();
  // Isi halaman diganti tanpa muat ulang (ganti-isi.js): pasang ke elemen baru.
  document.addEventListener('sas:isi-baru', pasang);
})();
