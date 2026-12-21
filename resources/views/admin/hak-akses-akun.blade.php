@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Atur akun dan akses')
{{-- HtmlString: @section meng-escape isinya dan kepala-c meng-escape lagi; tanpa ini & di query jadi &amp;amp;. --}}
@section('kembali', url()->query('/admin/akun', request()->only(['cari', 'satuan_id', 'status', 'page'])))

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
@php($tautanAksi = fn ($url) => url()->query($url, request()->only(['cari', 'satuan_id', 'status', 'page'])))
@php($akunSendiri = $target->is(auth()->user()))
<div class="adc-rapat">
<p class="adc-lede"><strong>{{ $target->nama }}</strong> · {{ $target->email }} · <span class="adc-status {{ $target->aktif ? 'is-ok' : 'is-off' }}">{{ $target->aktif ? 'Aktif' : 'Nonaktif' }}</span></p>

<section class="card panel" aria-labelledby="identitas-akun">
  <div class="panel-head"><div><h3 id="identitas-akun">Identitas akun</h3><p class="sub">Nama tampil di tiket dan catatan riwayat. Username dipakai untuk masuk.</p></div></div>
  <form method="post" action="{{ $tautanAksi('/admin/akun/'.$target->id.'/identitas') }}" class="adc-form is-dua">
    @csrf
    <label class="adc-field">Nama lengkap
      <input name="nama" value="{{ old('nama', $target->nama) }}" required maxlength="120">
      @error('nama')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Pangkat
      <input name="pangkat" value="{{ old('pangkat', $target->pangkat) }}" list="pangkat-pilihan" maxlength="60" placeholder="Contoh: AKP">
      @include('admin._pangkat-pilihan')
      @error('pangkat')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Username untuk masuk
      <input name="email" type="email" value="{{ old('email', $target->email) }}" required maxlength="255">
      <span class="adc-bantu">Mengganti username tidak mengeluarkan akun dari perangkat yang sedang masuk.</span>
      @error('email')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror
    </label>
    <div class="adc-tombol adc-field is-penuh"><button type="submit" class="fd-btn fd-btn-primary">Simpan identitas</button></div>
  </form>
  <div class="adc-tombol">
    <span class="sub">Status akun: <strong>{{ $target->aktif ? 'Aktif' : 'Nonaktif' }}</strong>. Akun nonaktif tidak bisa masuk.@if ($akunSendiri) Akun sendiri tidak dapat dinonaktifkan.@endif</span>
    @unless ($akunSendiri)
    <form method="post" action="{{ $tautanAksi('/admin/akun/'.$target->id.'/aktif') }}" @if ($target->aktif) onsubmit="return confirm('Nonaktifkan akun ini? Akun tidak bisa masuk sampai diaktifkan lagi.')" @endif>
      @csrf
      <input type="hidden" name="nonaktif" value="{{ $target->aktif ? 1 : 0 }}">
      <button type="submit" class="fd-btn-outline {{ $target->aktif ? 'adc-bahaya' : '' }}">{{ $target->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
    </form>
    @endunless
    @unless ($akunSendiri)
    <form method="post" action="{{ $tautanAksi('/admin/akun/'.$target->id.'/hapus') }}" onsubmit="return confirm('Hapus akun {{ e($target->email) }} selamanya? Tindakan ini tidak bisa dibatalkan. Akun yang sudah punya riwayat kerja tidak bisa dihapus.')">
      @csrf
      <button type="submit" class="fd-btn-outline adc-bahaya">Hapus akun</button>
    </form>
    @endunless
  </div>
</section>

<section class="card panel" id="penugasan-peran" aria-labelledby="judul-penugasan">
  <div class="panel-head"><div><h3 id="judul-penugasan">Peran dan wilayah</h3><p class="sub">Peran menentukan menu dan tindakan. Wilayah satuan menentukan data wilayah mana yang terlihat. Tanggal akhir peran yang sudah ada tetap tersimpan.</p></div></div>
  <div class="table-wrap"><table class="tix adc-kartu">
    <thead><tr><th scope="col">Peran</th><th scope="col">Wilayah satuan</th><th scope="col">Status</th><th scope="col"><span class="fd-sr">Tindakan</span></th></tr></thead>
    <tbody>
    @forelse ($penugasan as $tugas)
      @php($berakhir = $tugas->berlaku_sampai && $tugas->berlaku_sampai->isPast())
      <tr><td data-label="Peran"><strong>{{ $tugas->peran->nama }}</strong></td><td data-label="Wilayah satuan">{{ $tugas->cakupan->nama }}</td><td data-label="Status"><span class="adc-status {{ $berakhir ? '' : 'is-ok' }}">{{ $berakhir ? 'Berakhir' : 'Aktif' }}</span></td>
        <td><form method="post" action="{{ $tautanAksi('/admin/akun/'.$target->id.'/peran/'.$tugas->id.'/hapus') }}" onsubmit="return confirm('Hapus penugasan peran ini? Akun kehilangan menu dan data dari peran ini.')">@csrf<button class="fd-btn-outline adc-bahaya">Hapus</button></form></td></tr>
    @empty <tr><td colspan="4">Belum ada penugasan peran.</td></tr>@endforelse
    </tbody>
  </table></div>
  <form method="post" action="{{ $tautanAksi('/admin/akun/'.$target->id.'/peran') }}" class="adc-form is-dua">
    @csrf
    <label class="adc-field">Peran<select name="kode_peran" id="peran-akun" data-cari="Cari peran" required aria-invalid="{{ $errors->has('kode_peran') ? 'true' : 'false' }}"><option value="" @selected(! old('kode_peran')) disabled>Pilih peran</option>@foreach ($peran as $pilihan)<option value="{{ $pilihan->kode }}" @selected(old('kode_peran') === $pilihan->kode)>{{ $pilihan->nama }}</option>@endforeach</select>
      @error('kode_peran')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Wilayah satuan<select name="cakupan_satuan_id" id="satuan-akun" data-cari="Cari satuan" required aria-invalid="{{ $errors->has('cakupan_satuan_id') ? 'true' : 'false' }}"><option value="" @selected(! old('cakupan_satuan_id')) disabled>Pilih satuan</option>@foreach ($satuan as $pilihan)<option value="{{ $pilihan->id }}" @selected(old('cakupan_satuan_id') == $pilihan->id)>{{ $pilihan->nama }} · {{ $pilihan->jenis }} · {{ $pilihan->kode }}</option>@endforeach</select>
      <span class="adc-bantu">Semua satuan aktif kecuali Polres (Polres tidak punya akun). Ketik untuk mencari.</span>
      @error('cakupan_satuan_id')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror
      @error('berlaku_sampai')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror
    </label>
    <div class="adc-tombol adc-field is-penuh"><button type="submit" class="fd-btn fd-btn-primary">Tambah peran</button></div>
  </form>
</section>

<section class="card panel" aria-labelledby="judul-pengecualian">
  <div class="panel-head"><div><h3 id="judul-pengecualian">Pengecualian untuk {{ $target->nama }}</h3>
    <p class="sub">Peran: {{ $peranan->map(fn ($item) => $item->nama.' ('.$item->cakupan->nama.')')->implode(', ') ?: 'belum ada' }}. "Ikut peran" memakai hak dari peran. Pengecualian hanya berlaku untuk akun ini.</p></div></div>
  @if ($superAdmin)
    <p>Super Admin selalu punya semua hak, jadi tidak ada pengecualian.</p>
  @else
    <label class="adc-field ha-cari">Cari hak akses<input type="search" id="cari-hak-akun" placeholder="Cari hak akses" aria-controls="hak-akun" aria-describedby="status-hak-akun"></label>
    <div id="status-hak-akun" class="sub" aria-live="polite"></div>
    @if ($peranan->isEmpty())<p role="alert" class="adc-galat">Akun belum punya peran aktif, jadi pengecualian belum berlaku.</p>@endif
    <form method="post" action="{{ $tautanAksi('/admin/hak-akses/akun/'.$target->id) }}" class="adc-rapat">
      @csrf
      <div class="table-wrap">
        <table class="tix">
          <thead><tr><th scope="col">Hak akses</th><th scope="col">Dari peran</th><th scope="col">Untuk akun ini</th></tr></thead>
          <tbody id="hak-akun">
          @foreach ($grup as $namaGrup => $daftar)
            <tr><th colspan="3" scope="colgroup">{{ $namaGrup }}</th></tr>
            @foreach ($daftar as $hak)
              @php($nilai = array_key_exists($hak->value, $khusus) ? ($khusus[$hak->value] ? 'izinkan' : 'tolak') : 'ikut')
              <tr data-hak-row data-hak-grup="{{ $namaGrup }}">
                <td data-hak-label>{{ $hak->label() }}</td>
                <td>{{ in_array($hak->value, $dariPeran, true) ? 'Boleh' : 'Tidak' }}</td>
                <td><select name="hak[{{ $hak->value }}]" aria-label="{{ $hak->label() }}">
                  <option value="ikut" @selected($nilai === 'ikut')>Ikut peran</option>
                  <option value="izinkan" @selected($nilai === 'izinkan')>Izinkan</option>
                  <option value="tolak" @selected($nilai === 'tolak')>Tolak</option>
                </select></td>
              </tr>
            @endforeach
          @endforeach
          </tbody>
        </table>
      </div>
      <div class="adc-simpan">
        <span class="sub">Perubahan berlaku saat akun membuka halaman berikutnya.</span>
        <button type="submit" name="kembalikan" value="1" class="fd-btn-outline adc-bahaya" onclick="return confirm('Hapus semua pengecualian akun ini dan kembali ke hak bawaan peran?')">Kembalikan ke bawaan peran</button>
        <button type="submit" class="fd-btn fd-btn-primary">Simpan pengecualian</button>
      </div>
    </form>
  @endif
</section>

<section class="card panel" id="sandi-akun" aria-labelledby="judul-sandi-akun">
  <div class="panel-head"><h3 id="judul-sandi-akun">Kata sandi</h3></div>
  @if (! empty($kataSandiBaru))
    <div class="adc-sandi" role="status">
      <strong>Kata sandi sementara untuk {{ $kataSandiBaru['email'] }}:</strong>
      <code>{{ $kataSandiBaru['kata_sandi'] }}</code>
      <span class="adc-bantu">Catat sekarang. Kata sandi ini tidak ditampilkan lagi. Akun wajib menggantinya saat masuk berikutnya.</span>
    </div>
  @endif
  @unless ($akunSendiri)
    <p class="sub">Akun akan keluar dari perangkat yang sedang masuk dan dapat langsung memakai kata sandi baru.</p>
  @endunless
  <form method="post" action="{{ $tautanAksi('/admin/akun/'.$target->id.'/atur-sandi') }}" class="adc-form is-dua">
    @csrf
    @if ($akunSendiri)
      <label class="adc-field is-penuh">Kata sandi saat ini<input name="current_password" type="password" autocomplete="current-password" required>
        @error('current_password')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror
      </label>
    @endif
    <label class="adc-field">Kata sandi baru<input name="password" type="password" autocomplete="new-password" required minlength="10" maxlength="72">
      <span class="adc-bantu">Minimal 10 karakter.</span>
      @error('password')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Ulangi kata sandi baru<input name="password_confirmation" type="password" autocomplete="new-password" required minlength="10" maxlength="72"></label>
    <div class="adc-tombol adc-field is-penuh"><button type="submit" class="fd-btn fd-btn-primary">Simpan kata sandi baru</button></div>
  </form>
  @unless ($akunSendiri)
    <form method="post" action="{{ $tautanAksi('/admin/akun/'.$target->id.'/reset-sandi') }}" onsubmit="return confirm('Atur ulang kata sandi akun ini? Akun akan keluar dari semua perangkat.')" class="adc-tombol">
      @csrf
      <span class="sub">Atau buat kata sandi sementara otomatis. Akun wajib menggantinya saat masuk.</span>
      <button type="submit" class="fd-btn-outline adc-bahaya">Atur ulang kata sandi otomatis</button>
    </form>
  @endunless
</section>
</div>
<script>
document.getElementById('cari-hak-akun')?.addEventListener('input', (event) => {
  const rows = [...document.querySelectorAll('[data-hak-row]')];
  const query = event.target.value.trim().toLocaleLowerCase();
  rows.forEach((row) => {
    const judul = row.querySelector('[data-hak-label]').textContent.toLocaleLowerCase();
    row.hidden = !judul.includes(query) && !row.dataset.hakGrup.toLocaleLowerCase().includes(query);
  });
  document.getElementById('status-hak-akun').textContent = `${rows.filter((row) => !row.hidden).length} hak akses ditemukan.`;
  document.querySelectorAll('#hak-akun th[colspan]').forEach((header) => {
    let row = header.parentElement.nextElementSibling;
    header.parentElement.hidden = true;
    while (row && !row.querySelector('th[colspan]')) {
      if (!row.hidden) header.parentElement.hidden = false;
      row = row.nextElementSibling;
    }
  });
});
</script>
@endsection
