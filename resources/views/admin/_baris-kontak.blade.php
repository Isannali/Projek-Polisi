{{-- Satu baris kontak WhatsApp di dialog satuan; $i = kunci baris, $k = isian baris, $utama = kunci baris Piket, $galat = tas galat kontakSatuan (boleh null). --}}
<div class="kontak-baris">
  <input type="hidden" name="kontak[{{ $i }}][id]" value="{{ $k['id'] ?? '' }}">
  <label class="kontak-piket" title="Nomor bertanda Piket menerima link penanganan tiket"><input type="radio" name="utama" value="{{ $i }}" @checked((string) $utama === (string) $i)><span>Piket</span></label>
  <label class="adc-field">Nama kontak<input name="kontak[{{ $i }}][nama]" value="{{ $k['nama'] ?? '' }}" maxlength="80" placeholder="Nama petugas">@if ($galat)@foreach ($galat->get("kontak.$i.nama") as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif</label>
  <label class="adc-field">Bagian<input name="kontak[{{ $i }}][bagian]" value="{{ $k['bagian'] ?? '' }}" maxlength="80" placeholder="Opsional">@if ($galat)@foreach ($galat->get("kontak.$i.bagian") as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif</label>
  <label class="adc-field">Nomor WhatsApp<input name="kontak[{{ $i }}][telepon]" type="tel" inputmode="tel" value="{{ $k['telepon'] ?? '' }}" maxlength="20" placeholder="08xxxxxxxxxx">@if ($galat)@foreach ($galat->get("kontak.$i.telepon") as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif</label>
  <button type="button" class="fd-btn-outline adc-bahaya" data-kontak-hapus aria-label="Buang baris kontak">✕</button>
</div>
