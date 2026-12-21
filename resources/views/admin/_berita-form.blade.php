<form method="post" action="{{ $action }}" enctype="multipart/form-data" class="adc-form is-dua">
  @csrf
  <label class="adc-field is-penuh">Judul
    <input type="text" name="judul" value="{{ old('judul', $berita?->judul) }}" maxlength="150" required>
    <span class="adc-bantu">Tampil sebagai judul di halaman kegiatan publik. Alamat halaman dibuat dari judul.</span>
    @error('judul')<span class="adc-galat">{{ $message }}</span>@enderror
  </label>
  <label class="adc-field is-penuh">Ringkasan
    <input type="text" name="ringkasan" value="{{ old('ringkasan', $berita?->ringkasan) }}" maxlength="255" required>
    <span class="adc-bantu">Satu kalimat di kartu daftar berita, maksimal 255 karakter.</span>
    @error('ringkasan')<span class="adc-galat">{{ $message }}</span>@enderror
  </label>
  <label class="adc-field">Tanggal
    <input type="date" name="tanggal" value="{{ old('tanggal', $berita?->tanggal?->format('Y-m-d')) }}">
    <span class="adc-bantu">Tanggal kegiatan, bukan tanggal unggah.</span>
    @error('tanggal')<span class="adc-galat">{{ $message }}</span>@enderror
  </label>
  <label class="adc-field">Sumber
    <input type="text" name="sumber" value="{{ old('sumber', $berita?->sumber) }}" maxlength="150">
    <span class="adc-bantu">Misalnya Humas Polda. Tampil di bawah isi berita.</span>
    @error('sumber')<span class="adc-galat">{{ $message }}</span>@enderror
  </label>
  <label class="adc-field">Urutan
    <input type="number" name="urutan" value="{{ old('urutan', $berita?->urutan ?? 0) }}" min="0" max="999" required>
    <span class="adc-bantu">Angka kecil tampil lebih dulu.</span>
    @error('urutan')<span class="adc-galat">{{ $message }}</span>@enderror
  </label>
  <label class="adc-field is-penuh">Isi berita
    <textarea name="isi" rows="8" maxlength="10000">{{ old('isi', $berita?->isi) }}</textarea>
    <span class="adc-bantu">Pisahkan paragraf dengan satu baris kosong.</span>
    @error('isi')<span class="adc-galat">{{ $message }}</span>@enderror
  </label>
  <label class="adc-field is-penuh">Foto
    <input type="file" data-kompres name="foto" accept="image/jpeg,image/png,image/webp" {{ $berita ? '' : 'required' }}>
    <span class="adc-bantu">{{ $berita ? 'Kosongkan bila tidak diganti. ' : '' }}JPG, PNG, atau WEBP, maksimal 4 MB (foto diperkecil otomatis).</span>
    @error('foto')<span class="adc-galat">{{ $message }}</span>@enderror
  </label>
  <label class="adc-cek is-penuh">
    <input type="checkbox" name="tampil" value="1" {{ old('tampil', $berita ? $berita->tampil : true) ? 'checked' : '' }}>
    Publikasikan berita (langsung terlihat di halaman publik)
  </label>
  <div class="adc-tombol adc-field is-penuh"><button class="fd-btn fd-btn-primary">{{ $berita ? 'Simpan perubahan' : 'Tambah berita' }}</button></div>
</form>
<script src="/assets/js/kompres-unggah.js?v={{ filemtime(public_path('assets/js/kompres-unggah.js')) }}"></script>
