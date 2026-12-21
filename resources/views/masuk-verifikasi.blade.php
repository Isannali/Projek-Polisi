@extends('layouts.auth')

@section('title', 'Verifikasi · Polisi')

@section('auth-content')
<div class="auth-stack">
  <section class="auth-card" aria-labelledby="auth-title">
    <header class="auth-heading">
      <h2 id="auth-title">Verifikasi</h2>
      <p>Kami telah mengirim kode verifikasi 6 digit ke akun Anda. Kode berlaku {{ config('otp.masa_berlaku_menit') }} menit.</p>
    </header>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
    <form class="auth-form" method="post" action="/masuk/verifikasi" style="margin-top:20px">
      @csrf
      @error('kode')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
      @php($kodeLama = old('kode', ''))
      <fieldset style="border:0;margin:0;padding:0;display:flex;flex-direction:column;gap:10px">
        <legend class="auth-legend">Kode verifikasi (6 digit)</legend>
        <input type="hidden" id="kode" name="kode" value="{{ $kodeLama }}">
        <div class="auth-code-grid" aria-label="Masukkan enam digit kode">
          @for ($i = 0; $i < 6; $i++)
          <input class="auth-code-digit" type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit {{ $i + 1 }}" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" value="{{ $kodeLama[$i] ?? '' }}" required>
          @endfor
        </div>
      </fieldset>
      <button type="submit" class="auth-primary">Verifikasi dan masuk</button>
    </form>
    <form method="post" action="/masuk/verifikasi/kirim-ulang" class="auth-resend">
      @csrf
      <button type="submit" class="auth-secondary">Kirim ulang kode</button>
      <p class="auth-foot">Kode tidak datang? Periksa kembali nomor atau email yang terdaftar, atau hubungi admin Pusdatin di satuan Anda.</p>
    </form>
    <p class="auth-foot"><a href="/masuk">Bukan Anda? Masuk dengan akun lain</a></p>
  </section>
</div>
<script>
(function(){
  var digits=Array.prototype.slice.call(document.querySelectorAll('.auth-code-digit'));
  var hidden=document.getElementById('kode');
  function sync(){hidden.value=digits.map(function(input){return input.value;}).join('');}
  digits.forEach(function(input,index){
    input.addEventListener('input',function(){var value=input.value.replace(/\D/g,'');if(value.length>1){value.slice(0,6).split('').forEach(function(char,i){if(digits[i])digits[i].value=char;});}else{input.value=value.slice(0,1);}sync();if(input.value&&digits[Math.min(hidden.value.length,5)])digits[Math.min(hidden.value.length,5)].focus();});
    input.addEventListener('keydown',function(event){if(event.key==='Backspace'&&!input.value&&digits[index-1])digits[index-1].focus();});
    input.addEventListener('paste',function(event){var value=(event.clipboardData||window.clipboardData).getData('text').replace(/\D/g,'').slice(0,6);if(!value)return;event.preventDefault();value.split('').forEach(function(char,i){if(digits[i])digits[i].value=char;});sync();digits[Math.min(value.length,5)].focus();});
  });
  sync();
})();
</script>
@endsection
