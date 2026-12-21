@extends('layouts.auth')

@section('title', 'Masuk · Polisi')

@section('auth-content')
<div class="auth-stack">
  <section class="auth-card" aria-labelledby="auth-title">
    <header class="auth-heading">
      <h1 id="auth-title">Masuk</h1>
      <p>Gunakan akun institusi. Satu akun untuk satu orang.</p>
    </header>
    <form class="auth-form" method="post" action="/masuk" style="margin-top:20px">
      @csrf
      @error('login')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
      <div class="auth-field">
        <label for="login">Username</label>
        <input id="login" name="login" type="text" value="{{ old('login') }}" autocomplete="username" required>
      </div>
      <div class="auth-field">
        <label for="password">Kata sandi</label>
        <div class="auth-password">
          <input id="password" name="password" type="password" autocomplete="current-password" required>
          <button type="button" class="auth-password-toggle" aria-controls="password" aria-pressed="false" aria-label="Tampilkan kata sandi">Tampilkan</button>
        </div>
      </div>
      <button type="submit" class="auth-primary">Masuk</button>
      <p class="auth-foot">Copyright &copy; {{ date('Y') }} by LD97</p>
    </form>
  </section>
</div>
@include('partials.toggle-sandi')
<script>
  // Halaman masuk berarti belum ada sesi: hentikan notif perangkat lama agar tidak tampil untuk pengguna berikutnya.
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistration().then(function (reg) { return reg && reg.pushManager.getSubscription(); })
      .then(function (langganan) { if (langganan) langganan.unsubscribe(); }).catch(function () {});
  }
</script>
@endsection
