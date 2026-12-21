// Dialog e-flyer hoaks: buka/tutup (konfirmasi bila ada perubahan), pratinjau langsung dari isian yang belum disimpan,
// pilihan Edit | Pratinjau di ponsel, dan tombol salin teks.
(function () {
  var dlg = document.querySelector('[data-flyer-dialog]');
  if (!dlg || typeof dlg.showModal !== 'function') return;
  var form = dlg.querySelector('[data-flyer-form]');
  var img = dlg.querySelector('[data-flyer-img]');
  var bingkai = dlg.querySelector('[data-flyer-bingkai]');
  var label = dlg.querySelector('[data-flyer-label]');
  var catatan = dlg.querySelector('[data-flyer-catatan]');
  var awal = { src: img.getAttribute('src'), label: label.textContent, kelas: label.className, catatan: catatan.textContent };
  var tunda, ctrl, urlLama, ubah = false, kirim = false;

  function tampil(nama) {
    form.setAttribute('data-tampil', nama);
    dlg.querySelectorAll('[data-flyer-tampil]').forEach(function (b) {
      b.setAttribute('aria-selected', b.getAttribute('data-flyer-tampil') === nama ? 'true' : 'false');
    });
  }

  function buka() {
    tampil('edit');
    if (!dlg.open) dlg.showModal();
    var pertama = form.querySelector('[name="fakta"]');
    if (pertama && !pertama.value) pertama.focus();
  }

  function pulihkan() {
    form.reset();
    clearTimeout(tunda);
    if (ctrl) ctrl.abort();
    img.src = awal.src;
    label.textContent = awal.label;
    label.className = awal.kelas;
    catatan.textContent = awal.catatan;
    catatan.classList.remove('is-ubah');
    ubah = false;
  }

  function tutup() {
    if (ubah && !window.confirm('Tutup tanpa menyimpan? Perubahan pada e-flyer akan hilang.')) return;
    if (ubah) pulihkan();
    dlg.close();
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-flyer-buka]')) buka();
  });
  dlg.querySelectorAll('[data-flyer-tutup]').forEach(function (b) { b.addEventListener('click', tutup); });
  dlg.addEventListener('cancel', function (e) { e.preventDefault(); tutup(); });
  dlg.querySelectorAll('[data-flyer-tampil]').forEach(function (b) {
    b.addEventListener('click', function () { tampil(b.getAttribute('data-flyer-tampil')); });
  });
  form.addEventListener('submit', function () { kirim = true; ubah = false; });
  window.addEventListener('beforeunload', function (e) { if (ubah && !kirim) { e.preventDefault(); e.returnValue = ''; } });

  function muat() {
    if (ctrl) ctrl.abort();
    ctrl = window.AbortController ? new AbortController() : null;
    bingkai.classList.add('is-memuat');
    fetch(form.getAttribute('data-pratinjau'), {
      method: 'POST', body: new FormData(form), credentials: 'same-origin',
      headers: { Accept: 'image/png, application/json' }, signal: ctrl ? ctrl.signal : undefined
    }).then(function (r) {
      if (!r.ok || (r.headers.get('Content-Type') || '').indexOf('image/') !== 0) throw new Error('gagal');
      return r.blob();
    }).then(function (b) {
      var url = URL.createObjectURL(b);
      img.src = url;
      if (urlLama) URL.revokeObjectURL(urlLama);
      urlLama = url;
      bingkai.classList.remove('is-memuat');
    }).catch(function (e) {
      if (e && e.name === 'AbortError') return;
      bingkai.classList.remove('is-memuat');
      catatan.textContent = 'Pratinjau gagal dimuat. Periksa isian, lalu coba ketik lagi.';
    });
  }

  function berubah() {
    if (!ubah) {
      ubah = true;
      label.textContent = 'Belum disimpan';
      label.className = label.className.replace('is-ada', 'is-belum');
      catatan.textContent = 'Ada perubahan yang belum disimpan.';
      catatan.classList.add('is-ubah');
    }
    clearTimeout(tunda);
    tunda = setTimeout(muat, 500);
  }
  form.addEventListener('input', berubah);
  form.addEventListener('change', function (e) { if (e.target.type === 'checkbox') berubah(); });

  // Galat simpan: dialog langsung terbuka lagi dengan isian sebelumnya.
  if (dlg.hasAttribute('data-buka')) { buka(); berubah(); }

  var salin = dlg.querySelector('[data-flyer-salin]');
  if (!salin) return;
  var kotak = dlg.querySelector('[data-flyer-salin-teks]');
  var info = dlg.querySelector('[data-flyer-salin-status]');
  salin.addEventListener('click', function () {
    function pilih() { kotak.hidden = false; kotak.focus(); kotak.select(); info.textContent = 'Teks sudah dipilih. Tekan Ctrl+C (Cmd+C di Mac) untuk menyalin.'; }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(kotak.value).then(function () { info.textContent = 'Teks klarifikasi tersalin.'; }, pilih);
    } else { pilih(); }
  });
})();
