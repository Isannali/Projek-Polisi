{{-- Dipakai layouts.app dan dasbor (halaman berdiri sendiri): isi --fd-alat-h untuk kolom kanan .fd-rail yang menempel (feed.css),
     dan beri kelas is-lekat pada .fd-toolbar saat menempel supaya celah di atasnya ditutup (gaya-c.css). --}}
<script src="/assets/js/pudar-gulir.js?v={{ filemtime(public_path('assets/js/pudar-gulir.js')) }}" defer></script>
<script>
  (() => {
    let pengamat, wadah, alat;
    // Tinggi bilah alat yang menempel, untuk kolom kanan (.fd-rail) yang menempel di bawahnya.
    const pasangRail = () => {
      pengamat?.disconnect();
      if (!alat || !document.querySelector('.fd-grid > .fd-rail') || !window.ResizeObserver) return;
      const atur = () => document.documentElement.style.setProperty('--fd-alat-h', (alat.offsetHeight + 8) + 'px');
      pengamat = new ResizeObserver(atur);
      pengamat.observe(alat);
      atur();
    };
    // Celah di atas bilah lekat = jarak tepi atas wadah gulir ke bilah; diukur, karena padding wadah beda per tata letak.
    const periksaLekat = () => {
      if (!alat || !alat.isConnected) return;
      const gulir = wadah === window ? window.scrollY : wadah.scrollTop;
      const batas = wadah === window ? 0 : wadah.getBoundingClientRect().top;
      const gaya = getComputedStyle(alat);
      const jarak = alat.getBoundingClientRect().top - batas;
      const lekat = gaya.position === 'sticky' && gulir > 0
        && jarak <= parseFloat(gaya.top) + (wadah === window ? 0 : parseFloat(getComputedStyle(wadah).paddingTop)) + 2;
      if (lekat) alat.style.setProperty('--fd-lekat-celah', Math.max(jarak, 0) + 'px');
      alat.classList.toggle('is-lekat', lekat);
    };
    const wadahGulir = (el) => {
      for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
        if (/(auto|scroll)/.test(getComputedStyle(p).overflowY)) return p;
      }
      return window;
    };
    const pasang = () => {
      wadah?.removeEventListener('scroll', periksaLekat);
      alat = document.querySelector('.fd-toolbar');
      wadah = alat ? wadahGulir(alat) : null;
      pasangRail();
      if (!alat) return;
      wadah.addEventListener('scroll', periksaLekat, { passive: true });
      periksaLekat();
    };
    pasang();
    // Wadah gulir bisa berganti saat lebar layar berubah (jendela di HP/tablet, main di desktop): cari ulang.
    window.addEventListener('resize', pasang, { passive: true });
    // Bilah alat diganti tanpa muat ulang (ganti-isi.js): amati yang baru.
    document.addEventListener('sas:isi-baru', pasang);
  })();
</script>
