{{-- Pesan hasil aksi untuk halaman yang berdiri sendiri (tanpa layouts.app), misalnya Ringkasan. --}}
@if (session('galat'))
<div class="callout bad" role="alert">{{ session('galat') }}</div>
@endif
@if (session('status'))
<div class="callout good" role="status">{{ session('status') }}</div>
@endif
