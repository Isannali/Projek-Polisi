{{-- Dipakai Topik (dasbor._pil), Antrean masuk (alarm._pil), dan Respon (tiket._pil): grup .fd-pills-level dengan data-level-dasar (dan data-param bila nama parameternya bukan level), tiap pil level dengan data-level. --}}
<script>
// Pilih beberapa level dulu; data dimuat sekali, sesaat setelah klik terakhir (4 Desember 2026). Tanpa JS, tiap pil tetap tautan biasa.
(() => {
  const grup = document.querySelector('.fd-pills-level');
  if (!grup) return;
  let jeda;
  grup.addEventListener('click', (e) => {
    const pil = e.target.closest('[data-level]');
    if (!pil || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    const aktif = pil.classList.toggle('is-aktif');
    pil.setAttribute('aria-pressed', aktif ? 'true' : 'false');
    const dipilih = [...grup.querySelectorAll('[data-level].is-aktif')].map((p) => p.dataset.level);
    grup.querySelector('a:not([data-level])').classList.toggle('is-aktif', dipilih.length === 0);
    grup.classList.add('is-menunggu');
    clearTimeout(jeda);
    jeda = setTimeout(() => {
      // Grup yang sedang tampil, bukan yang tertangkap: klik filter lain bisa menukar isi halaman selama jeda.
      const kini = document.querySelector('.fd-pills-level') || grup;
      const tujuan = new URL(kini.dataset.levelDasar, location.origin);
      if (dipilih.length) tujuan.searchParams.set(kini.dataset.param || 'level', dipilih.join(','));
      window.gantiIsi ? window.gantiIsi(tujuan.href) : location.assign(tujuan);
    }, 900);
  });
})();
</script>
