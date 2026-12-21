{{-- Satu baris akun media sosial di dialog satuan; $i = kunci baris, $galat = tas galat akunSatuan (boleh null). --}}
<div class="akun-baris">
  <label class="adc-field">Platform<select name="akun[{{ $i }}][platform]">@foreach (['instagram', 'tiktok', 'facebook', 'threads', 'x', 'youtube'] as $platform)<option value="{{ $platform }}" @selected(($a['platform'] ?? '') === $platform)>{{ \App\Enums\Platform::label($platform) }}</option>@endforeach</select>@if ($galat)@foreach ($galat->get("akun.$i.platform") as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif</label>
  <label class="adc-field">Akun<input name="akun[{{ $i }}][handle]" value="{{ $a['handle'] ?? '' }}" maxlength="200" placeholder="&#64;akun atau tautan profil">@if ($galat)@foreach ($galat->get("akun.$i.handle") as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif</label>
  <button type="button" class="fd-btn-outline adc-bahaya" data-akun-hapus aria-label="Buang baris akun">✕</button>
</div>
