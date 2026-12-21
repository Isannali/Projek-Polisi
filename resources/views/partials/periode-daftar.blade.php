{{-- Pemilih periode di kanan atas halaman daftar (Tiket, Data Sentimen), bentuk sama dengan Ringkasan. Perlu $rk (App\Support\PeriodeDaftar) dan $aksi. --}}
@include('partials.periode-pilih', ['aksi' => $aksi])
<script>
  // Tutup saat klik di luar atau Escape, seperti di Ringkasan.
  (function () {
    var d = document.currentScript.previousElementSibling;
    document.addEventListener('click', function (e) { if (d.open && !d.contains(e.target)) { d.open = false; } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && d.open) { d.open = false; d.querySelector('summary').focus(); } });
  })();
</script>
