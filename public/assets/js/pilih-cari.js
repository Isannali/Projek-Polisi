/* Combobox dari <select data-cari="Cari …">. API: markup saja; tanpa JS select biasa tetap bekerja.
   Event "change" pada select asli dipicu saat pilihan berubah; pilih-cari:segarkan memuat ulang dari opsi. */
(() => {
  let n = 0;
  const MAKS = 100;
  function pasang(select) {
    if (select.dataset.cariAktif) return;
    select.dataset.cariAktif = '1';
    const id = `cari-${++n}`;
    const wrap = document.createElement('div');
    wrap.className = 'cari-wrap';
    const input = document.createElement('input');
    input.type = 'text';
    input.id = select.id ? `${select.id}-cari` : id;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', `${id}-list`);
    input.autocomplete = 'off';
    input.placeholder = select.dataset.cari;
    input.setAttribute('aria-label', select.dataset.cari);
    if (!select.getAttribute('aria-label')) select.setAttribute('aria-label', select.dataset.cari);
    if (select.disabled) input.disabled = true;
    if (select.getAttribute('aria-invalid')) input.setAttribute('aria-invalid', select.getAttribute('aria-invalid'));
    const daftar = document.createElement('ul');
    daftar.id = `${id}-list`;
    daftar.className = 'cari-list';
    daftar.setAttribute('role', 'listbox');
    daftar.hidden = true;
    const status = document.createElement('span');
    status.className = 'cari-status';
    status.setAttribute('aria-live', 'polite');
    select.before(wrap);
    wrap.append(input, daftar, status, select);
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    // Label bawaan (for=id select) diarahkan ke input.
    if (select.id) document.querySelectorAll(`label[for="${select.id}"]`).forEach((l) => l.setAttribute('for', input.id));

    let cocok = [];
    let aktif = -1;
    const teksTerpilih = () => {
      const o = select.selectedOptions[0];
      return o && !o.disabled ? o.text.trim() : '';
    };
    const tutup = () => { daftar.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); aktif = -1; };
    const sorot = (i) => {
      daftar.querySelectorAll('.cari-aktif').forEach((li) => li.classList.remove('cari-aktif'));
      aktif = i;
      const li = daftar.children[i];
      if (li) { li.classList.add('cari-aktif'); input.setAttribute('aria-activedescendant', li.id); li.scrollIntoView({ block: 'nearest' }); }
    };
    const pilih = (opt) => {
      select.value = opt.value;
      input.value = opt.text.trim();
      tutup();
      select.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const render = (q) => {
      const kata = q.trim().toLocaleLowerCase();
      cocok = [...select.options].filter((o) => !o.disabled && !o.hidden && (!kata || o.text.toLocaleLowerCase().includes(kata)));
      daftar.replaceChildren();
      cocok.slice(0, MAKS).forEach((o, i) => {
        const li = document.createElement('li');
        li.id = `${id}-o${i}`;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', String(o.value === select.value && !o.disabled));
        li.textContent = o.text.trim();
        li.addEventListener('mousedown', (e) => { e.preventDefault(); pilih(o); });
        daftar.append(li);
      });
      if (!cocok.length) {
        const li = document.createElement('li');
        li.className = 'cari-kosong';
        li.textContent = 'Tidak ada pilihan yang cocok.';
        daftar.append(li);
      }
      daftar.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      // Daftar tidak boleh terpotong wadah bergulir (panel rincian, dialog): bila ruang di bawah kurang, buka ke atas dan sesuaikan tingginya.
      let tepi = { top: 0, bottom: innerHeight };
      for (let p = wrap.parentElement; p && p !== document.body; p = p.parentElement) {
        if (/auto|scroll|hidden/.test(getComputedStyle(p).overflowY)) { const k = p.getBoundingClientRect(); tepi = { top: Math.max(0, k.top), bottom: Math.min(innerHeight, k.bottom) }; break; }
      }
      const kotak = input.getBoundingClientRect();
      const bawah = tepi.bottom - kotak.bottom - 12, atas = kotak.top - tepi.top - 12;
      const keAtas = bawah < 200 && atas > bawah;
      daftar.classList.toggle('cari-atas', keAtas);
      daftar.style.maxHeight = Math.max(120, Math.min(320, keAtas ? atas : bawah)) + 'px';
      status.textContent = cocok.length ? `${cocok.length} pilihan ditemukan.` : 'Tidak ada pilihan yang cocok.';
      sorot(cocok.length ? 0 : -1);
    };
    input.value = teksTerpilih();
    input.addEventListener('focus', () => input.select());
    input.addEventListener('click', () => { if (daftar.hidden) render(''); });
    input.addEventListener('input', () => {
      render(input.value);
      if (!input.value) { const kosong = [...select.options].find((o) => o.value === '' && !o.disabled); if (kosong) select.value = ''; else select.selectedIndex = -1; }
    });
    input.addEventListener('keydown', (e) => {
      const buka = !daftar.hidden;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (!buka) { render(''); return; }
        const maks = Math.min(cocok.length, MAKS);
        if (maks) sorot((aktif + (e.key === 'ArrowDown' ? 1 : -1) + maks) % maks);
      } else if (e.key === 'Enter' && buka) {
        e.preventDefault();
        if (cocok[aktif]) pilih(cocok[aktif]);
      } else if (e.key === 'Escape' && buka) {
        e.preventDefault();
        input.value = teksTerpilih();
        tutup();
      }
    });
    input.addEventListener('blur', () => { tutup(); input.value = teksTerpilih(); });
    // Validasi bawaan (required) diarahkan ke kolom yang terlihat.
    select.addEventListener('invalid', () => { input.focus(); input.setCustomValidity('Pilih salah satu.'); input.reportValidity(); });
    select.addEventListener('change', () => { input.setCustomValidity(''); input.value = teksTerpilih(); });
    input.addEventListener('input', () => input.setCustomValidity(''));
  }
  const mulai = () => document.querySelectorAll('select[data-cari]').forEach(pasang);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai); else mulai();
  // Isi diganti tanpa muat ulang (ganti-isi.js): pasang pada <select> baru; yang sudah aktif dilewati.
  document.addEventListener('sas:isi-baru', mulai);
})();
