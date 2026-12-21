// Panel bergulir: tepi atas/bawah memudar selama masih ada isi di baliknya, supaya isi tidak tampak terpotong.
// Gaya lapisannya ada di theme-shared.css (.pudar-gulir); padding, jarak, dan warna latar dibaca dari panelnya sendiri.
(() => {
  const PILIH = '.fd-grid > .fd-rail, .ews-detail, .ant-grid > .ant-daftar';
  const latar = (el) => {
    for (let p = el; p; p = p.parentElement) {
      const w = getComputedStyle(p).backgroundColor;
      if (w && w !== 'transparent' && !/rgba\([^)]*,\s*0\)$/.test(w)) return w;
    }
    return '#fff';
  };
  const atur = (el) => {
    el.classList.toggle('pudar-atas', el.scrollTop > 1);
    el.classList.toggle('pudar-bawah', el.scrollTop + el.clientHeight < el.scrollHeight - 1);
  };
  const pasang = () => document.querySelectorAll(PILIH).forEach((el) => {
    const g = getComputedStyle(el);
    // Hanya panel yang memang bergulir; di layar kecil panel ini ikut halaman (dan rail bisa berupa grid).
    const gulir = /(auto|scroll)/.test(g.overflowY) && g.display === 'flex';
    el.classList.toggle('pudar-gulir', gulir);
    if (!gulir) { el.classList.remove('pudar-atas', 'pudar-bawah'); return; }
    const v = { pt: g.paddingTop, pb: g.paddingBottom, pl: g.paddingLeft, pr: g.paddingRight, gap: g.rowGap === 'normal' ? '0px' : g.rowGap };
    for (const k in v) el.style.setProperty('--pudar-' + k, v[k]);
    el.style.setProperty('--pudar-warna', latar(el));
    if (!el.dataset.pudar) {
      el.dataset.pudar = '1';
      new MutationObserver(() => atur(el)).observe(el, { childList: true, subtree: true });
    }
    atur(el);
  });
  document.addEventListener('scroll', (e) => { if (e.target.classList?.contains('pudar-gulir')) atur(e.target); }, { capture: true, passive: true });
  addEventListener('resize', pasang, { passive: true });
  document.addEventListener('sas:isi-baru', pasang);
  pasang();
})();
