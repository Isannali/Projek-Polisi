{{-- Satu penjelasan angka per halaman, tampil sebagai pop-up; isinya didorong oleh keterangan-metrik, keterangan-sentimen, dan alarm._petunjuk-skor. Tombol [data-skor-info] di mana pun membukanya. --}}
@hasstack('cara-baca')
@unless (View::hasSection('cara-baca-atas'))
<p class="cara-baca"><button type="button" class="cara-baca-buka" data-skor-info aria-haspopup="dialog" aria-controls="cara-baca">Cara membaca angka</button></p>
@endunless
<dialog class="cara-baca-dialog" id="cara-baca" aria-labelledby="cara-baca-judul">
  <div class="cara-baca-bingkai">
    <div class="cara-baca-kepala"><h2 id="cara-baca-judul">Penjelasan angka</h2><button type="button" class="cara-baca-tutup" data-tutup-cara-baca aria-label="Tutup">×</button></div>
    <div class="cara-baca-isi">@stack('cara-baca')</div>
  </div>
</dialog>
<script>
  // Delegasi: tombol [data-skor-info] bisa muncul di panel rincian setelah skrip ini. Klik di luar bingkai menutup.
  // Skrip ini jalan lagi tiap isi halaman ditukar (ganti-isi.js); pendengarnya cukup sekali.
  if (!window.caraBacaTerpasang) document.addEventListener('click', (e) => {
    const d = document.getElementById('cara-baca');
    if (!d) return;
    if (e.target.closest('[data-skor-info]')) { e.preventDefault(); d.showModal(); }
    else if (e.target.closest('[data-tutup-cara-baca]') || e.target === d) d.close();
  });
  window.caraBacaTerpasang = true;
</script>
@endif
