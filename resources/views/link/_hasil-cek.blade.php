@if ($bisaHasilCek && empty($hanyaWilayah))
  <h2>Hasil cek</h2>
  @if ($hasilCek)
    <p>Hasil cek terakhir: <strong>{{ \App\Models\HasilCek::LABEL[$hasilCek->hasil] ?? $hasilCek->hasil }}</strong>. Pilih lagi bila perlu dikoreksi.</p>
  @else
    <p><strong>Belum dicatat.</strong> Catat Benar atau Hoaks sebagai hasil cek Polres ini. Polda baru bisa menutup tiket setelah hasil cek dicatat. Untuk Hoaks, bukti harus sudah diunggah.</p>
  @endif
  @error('hasil')<p class="galat" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="/p/{{ $token }}/hasil-cek">
    @csrf
    <label for="hasil">Hasil cek</label>
    <select id="hasil" name="hasil" required>
      @foreach (\App\Models\HasilCek::LABEL as $kode => $label)<option value="{{ $kode }}" @selected(old('hasil') === $kode)>{{ $label }}</option>@endforeach
    </select>
    <label for="alasan">Alasan (wajib untuk Belum terverifikasi, Di luar kewenangan, dan Bukan wilayah kami)</label>
    <textarea id="alasan" name="alasan" rows="2" maxlength="1000">{{ old('alasan') }}</textarea>
    <button type="submit">Catat hasil cek</button>
  </form>
@elseif ($hasilCek && empty($hanyaWilayah))
  <p>Hasil cek terakhir: <strong>{{ \App\Models\HasilCek::LABEL[$hasilCek->hasil] ?? $hasilCek->hasil }}</strong></p>
@endif
@if ((! $bisaHasilCek || ! empty($hanyaWilayah)) && $bisaSalahWilayah)
  <h2>Bukan wilayah kami?</h2>
  <p>Bila lokasi kejadian di luar wilayah Anda, beri tahu Polda supaya link dipindahkan ke Polres yang benar.</p>
  @error('hasil')<p class="galat" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="/p/{{ $token }}/hasil-cek">
    @csrf
    <input type="hidden" name="hasil" value="salah_wilayah">
    <label for="alasan-wilayah">Lokasi sebenarnya (wajib)</label>
    <textarea id="alasan-wilayah" name="alasan" rows="2" maxlength="1000" required placeholder="Contoh: kejadian di Kabupaten Jombang">{{ old('alasan') }}</textarea>
    @error('alasan')<p class="galat" role="alert">{{ $message }}</p>@enderror
    <button type="submit">Bukan wilayah kami</button>
  </form>
@endif
