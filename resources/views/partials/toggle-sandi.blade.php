{{-- Tombol tampilkan/sembunyikan untuk setiap .auth-password di halaman. --}}
<script>
(function () {
  document.querySelectorAll('.auth-password').forEach(function (kotak) {
    var isian = kotak.querySelector('input');
    var tombol = kotak.querySelector('.auth-password-toggle');
    if (!isian || !tombol) return;
    tombol.addEventListener('click', function () {
      var tampil = isian.type === 'password';
      isian.type = tampil ? 'text' : 'password';
      tombol.textContent = tampil ? 'Sembunyikan' : 'Tampilkan';
      tombol.setAttribute('aria-pressed', tampil ? 'true' : 'false');
      tombol.setAttribute('aria-label', tampil ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
      isian.focus();
    });
  });
})();
</script>
