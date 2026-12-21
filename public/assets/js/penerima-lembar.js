/* Daftar penerima lembar disposisi yang dinamis: tambah/hapus baris, tag "disarankan" hilang bila pilihan diganti.
   Delegasi di document agar tetap jalan setelah isi halaman diganti (ganti-isi.js). Tanpa JS: baris awal tetap terkirim. */
(() => {
  const daftarDari = (el) => el.closest('form').querySelector('[data-penerima-daftar]');
  function segarkan(daftar) {
    const baris = [...daftar.querySelectorAll('.tk-penerima-baris')];
    baris.forEach((b, i) => {
      const sel = b.querySelector('select');
      const khusus = b.querySelector('.tk-penerima-khusus');
      const wrap = b.querySelector('.tk-penerima-khusus-wrap');
      const modeKhusus = sel.value === 'khusus';
      wrap.hidden = !modeKhusus;
      khusus.required = modeKhusus;
      const nama = modeKhusus ? `: ${khusus.value.trim() || 'satuan khusus'}` : sel.selectedOptions[0]?.value ? `: ${sel.selectedOptions[0].text.trim()}` : ' (kosong)';
      sel.setAttribute('aria-label', `Penerima ${i + 1}`);
      khusus.setAttribute('aria-label', `Nama satuan khusus penerima ${i + 1}`);
      const cari = b.querySelector('.cari-wrap input');
      if (cari) cari.setAttribute('aria-label', `Penerima ${i + 1}, cari satuan`);
      const hapus = b.querySelector('[data-penerima-hapus]');
      hapus.hidden = false;
      hapus.setAttribute('aria-label', `Hapus penerima ${i + 1}${nama}`);
      const tag = b.querySelector('.tk-tag-saran');
      tag.hidden = !(sel.dataset.saran && sel.value === sel.dataset.saran);
    });
    daftar.closest('form').querySelector('[data-penerima-tambah]').hidden = false;
  }
  function tambah(daftar) {
    const baris = daftar.closest('form').querySelector('[data-penerima-templat]').content.firstElementChild.cloneNode(true);
    daftar.append(baris);
    document.dispatchEvent(new Event('sas:isi-baru')); // pilih-cari.js memperindah select baru
    segarkan(daftar);
    return baris;
  }
  const mulai = () => document.querySelectorAll('[data-penerima-daftar]').forEach(segarkan);
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-penerima-tambah], [data-penerima-hapus]');
    if (!t) return;
    const daftar = daftarDari(t);
    if (t.matches('[data-penerima-tambah]')) { tambah(daftar).querySelector('.cari-wrap input, select').focus(); return; }
    const baris = t.closest('.tk-penerima-baris');
    const sisa = daftar.querySelectorAll('.tk-penerima-baris').length - 1;
    baris.remove();
    // Baris terakhir dihapus: sisakan satu baris kosong.
    const fokus = sisa ? daftar.querySelector('.tk-penerima-baris:last-child') : tambah(daftar);
    segarkan(daftar);
    fokus.querySelector('.cari-wrap input, select').focus();
  });
  document.addEventListener('change', (e) => {
    const daftar = e.target.closest('[data-penerima-daftar]');
    if (!daftar) return;
    segarkan(daftar);
    if (e.target.matches('select') && e.target.value === 'khusus') e.target.closest('.tk-penerima-baris').querySelector('.tk-penerima-khusus').focus();
  });
  document.addEventListener('input', (e) => { if (e.target.matches('.tk-penerima-khusus')) segarkan(e.target.closest('[data-penerima-daftar]')); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai); else mulai();
  document.addEventListener('sas:isi-baru', mulai);

  // Langkah perintah buatan sendiri: baris centang baru; tanpa JS isian tetap terkirim sebagai perintah_lain.
  const MAKS_LANGKAH = 10;
  const langkahAktif = (set) => [...set.querySelectorAll('input[name="perintah[]"]')];
  function segarkanLangkah(set) {
    const penuh = langkahAktif(set).length >= MAKS_LANGKAH;
    set.querySelector('[data-langkah-tambah]').disabled = penuh;
    set.querySelector('[data-langkah-catatan]').textContent = penuh ? 'Paling banyak 10 langkah.' : '';
  }
  function tambahLangkah(input) {
    const set = input.closest('fieldset');
    const teks = input.value.trim();
    if (!teks || langkahAktif(set).length >= MAKS_LANGKAH) return;
    if (langkahAktif(set).some((c) => c.value.trim().toLowerCase() === teks.toLowerCase())) { set.querySelector('[data-langkah-catatan]').textContent = 'Langkah ini sudah ada.'; input.focus(); return; }
    const label = document.createElement('label');
    label.className = 'tk-centang tk-centang-sendiri';
    const cek = document.createElement('input');
    cek.type = 'checkbox'; cek.name = 'perintah[]'; cek.value = teks; cek.checked = true;
    const isi = document.createElement('span');
    isi.textContent = teks;
    const hapus = document.createElement('button');
    hapus.type = 'button'; hapus.className = 'tk-langkah-hapus'; hapus.dataset.langkahHapus = '';
    hapus.setAttribute('aria-label', `Hapus langkah ${teks}`);
    hapus.innerHTML = '<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 4l8 8M12 4l-8 8"/></svg>';
    label.append(cek, isi, hapus);
    set.querySelector('.tk-langkah-tambah').before(label);
    input.value = '';
    segarkanLangkah(set);
    input.focus();
  }
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-langkah-tambah], [data-langkah-hapus]');
    if (!t) return;
    e.preventDefault(); // tombol di dalam label: jangan ikut mengubah centang
    const set = t.closest('fieldset');
    if (t.matches('[data-langkah-tambah]')) { tambahLangkah(set.querySelector('#tk-perintah-lain')); return; }
    t.closest('.tk-centang-sendiri').remove();
    segarkanLangkah(set);
    set.querySelector('#tk-perintah-lain').focus();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter' || e.target.id !== 'tk-perintah-lain') return;
    e.preventDefault();
    tambahLangkah(e.target);
  });
  document.addEventListener('change', (e) => { if (e.target.matches('input[name="perintah[]"]')) segarkanLangkah(e.target.closest('fieldset')); });
  const mulaiLangkah = () => document.querySelectorAll('[data-langkah-tambah]').forEach((b) => segarkanLangkah(b.closest('fieldset')));
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulaiLangkah); else mulaiLangkah();
  document.addEventListener('sas:isi-baru', mulaiLangkah);
})();
