@extends('layouts.auth')

@section('title', 'Ganti kata sandi · Polisi')

@section('auth-content')
<div class="auth-stack">
  <section class="auth-card" aria-labelledby="auth-title">
    <header class="auth-heading">
      <h1 id="auth-title">Ganti kata sandi</h1>
      @php($wajibGanti = auth()->user()?->harus_ganti_sandi)
      <p>{{ $wajibGanti ? 'Kata sandi awal harus diganti sebelum memakai Polisi.' : 'Masukkan kata sandi saat ini, lalu kata sandi baru. Anda tetap masuk setelah menyimpan.' }}</p>
    </header>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
    <form class="auth-form" method="post" action="/ganti-kata-sandi" style="margin-top:20px">
      @csrf
      <div class="auth-field">
        <label for="kata_sandi_lama">Kata sandi saat ini</label>
        <div class="auth-password">
          <input id="kata_sandi_lama" name="kata_sandi_lama" type="password" autocomplete="current-password" required>
          <button type="button" class="auth-password-toggle" aria-controls="kata_sandi_lama" aria-pressed="false" aria-label="Tampilkan kata sandi">Tampilkan</button>
        </div>
        @error('kata_sandi_lama')<span class="auth-error" role="alert">{{ $message }}</span>@enderror
      </div>
      <div class="auth-field">
        <label for="kata_sandi_baru">Kata sandi baru (minimal 10 karakter)</label>
        <div class="auth-password">
          <input id="kata_sandi_baru" name="kata_sandi_baru" type="password" autocomplete="new-password" minlength="10" required>
          <button type="button" class="auth-password-toggle" aria-controls="kata_sandi_baru" aria-pressed="false" aria-label="Tampilkan kata sandi">Tampilkan</button>
        </div>
        @error('kata_sandi_baru')<span class="auth-error" role="alert">{{ $message }}</span>@enderror
      </div>
      <button type="submit" class="auth-primary">Simpan kata sandi</button>
      @unless ($wajibGanti)<p class="auth-foot"><a href="/pengaturan">Batal, kembali ke Pengaturan</a></p>@endunless
      <p class="auth-audit"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"></rect><path d="M8 11V8a4 4 0 0 1 8 0v3"></path></svg>Perubahan kata sandi tercatat di catatan riwayat.</p>
    </form>
  </section>
</div>
@include('partials.toggle-sandi')
@endsection
