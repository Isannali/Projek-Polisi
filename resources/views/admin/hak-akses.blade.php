@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Hak akses')
@section('petunjuk', 'Atur menu, halaman, dan tindakan tiap peran. Berlaku untuk semua akun di peran itu. Super Admin punya semua hak. Mabes punya semua hak tindakan, tetapi menunya mengikuti centang di sini. Wilayah data tetap mengikuti satuan akun. Pengecualian untuk satu akun diatur di tab Akun.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
<div class="adc-rapat">

<section class="card panel" aria-labelledby="judul-hak-peran">
  <div class="panel-head"><div><h3 id="judul-hak-peran">Hak per peran</h3><p class="sub">Centang hak yang boleh dipakai tiap peran, lalu simpan.</p></div></div>
  @if ($errors->any())<div role="alert" class="adc-galat">{{ $errors->first() }}</div>@endif
  <form method="post" action="/admin/hak-akses" class="adc-rapat">
    @csrf
    <div class="ha-gulir">
      <table class="ha-tabel">
        <thead>
          <tr>
            <th scope="col">Hak akses</th>
            @foreach ($peran as $item)
              <th scope="col">{{ $item->nama }}
                @if ($item->dasar !== \App\Enums\PeranKode::SuperAdmin)<input type="hidden" name="peran[]" value="{{ $item->id }}">@endif
              </th>
            @endforeach
          </tr>
        </thead>
        <tbody>
        @foreach ($grup as $namaGrup => $daftar)
          <tr class="ha-grup"><th colspan="{{ $peran->count() + 1 }}" scope="colgroup"><span>{{ $namaGrup }}</span></th></tr>
          @foreach ($daftar as $hak)
            <tr>
              <th scope="row">{{ $hak->label() }}</th>
              @foreach ($peran as $item)
                @php($tetap = $item->dasar === \App\Enums\PeranKode::SuperAdmin)
                @if ($hak === \App\Enums\Hak::PengambilanManual && ! $tetap)
                <td><span class="sub">Diatur per akun</span></td>
                @else
                <td><label class="ha-sel"><input type="checkbox" name="hak[{{ $item->id }}][]" value="{{ $hak->value }}" aria-label="{{ $hak->label() }} untuk {{ $item->nama }}" @checked(in_array($hak->value, $item->daftarHak(), true)) @disabled($tetap)></label></td>
                @endif
              @endforeach
            </tr>
          @endforeach
        @endforeach
        </tbody>
      </table>
    </div>
    <div class="adc-simpan">
      <span class="sub">Centang lalu simpan. Akun melihat perubahan di halaman berikutnya yang dibuka.</span>
      <button type="submit" class="fd-btn fd-btn-primary">Simpan hak akses</button>
    </div>
  </form>
</section>

<section class="card panel" aria-labelledby="judul-tambah-peran">
  <div class="panel-head"><div><h3 id="judul-tambah-peran">Tambah peran baru</h3><p class="sub">Peran dasar menentukan wilayah data dan hak awal. Hak peran baru bisa diubah di tabel di atas.</p></div></div>
  <form method="post" action="/admin/hak-akses/peran" class="adc-form is-dua">
    @csrf
    <label class="adc-field">Nama peran<input name="nama" value="{{ old('nama') }}" maxlength="60" required><span class="adc-bantu">Tampil di daftar akun dan di pilihan peran.</span></label>
    <label class="adc-field">Peran dasar<select name="dasar" required>@foreach ($dasar as $kode)<option value="{{ $kode->value }}">{{ $kode->label() }}</option>@endforeach</select><span class="adc-bantu">Wilayah data dan hak awal disalin dari peran ini.</span></label>
    <div class="adc-tombol adc-field is-penuh"><button type="submit" class="fd-btn fd-btn-primary">Tambah peran</button></div>
  </form>
</section>

<section class="card panel" aria-labelledby="judul-kembalikan">
  <div class="panel-head"><div><h3 id="judul-kembalikan">Kembalikan atau hapus peran</h3><p class="sub">Mengembalikan peran menghapus perubahan centang, lalu peran memakai hak bawaan lagi. Peran buatan sendiri bisa dihapus.</p></div></div>
  <div class="adc-tombol">
    @foreach ($peran as $item)
      @if ($item->hak !== null)
        <form method="post" action="/admin/hak-akses/peran/{{ $item->id }}/kembalikan" onsubmit="return confirm('Kembalikan hak peran ini ke bawaan?')">@csrf<button type="submit" class="fd-btn-outline">Kembalikan {{ $item->nama }}</button></form>
      @endif
      @unless ($item->bawaan())
        <form method="post" action="/admin/hak-akses/peran/{{ $item->id }}/hapus" onsubmit="return confirm('Hapus peran ini?')">@csrf<button type="submit" class="fd-btn-outline adc-bahaya">Hapus {{ $item->nama }}</button></form>
      @endunless
    @endforeach
    @if ($peran->every(fn ($item) => $item->hak === null && $item->bawaan()))<p class="sub">Semua peran masih memakai hak bawaan.</p>@endif
  </div>
  <form method="post" action="/admin/hak-akses/kembalikan" onsubmit="return confirm('Kembalikan hak semua peran ke bawaan?')" class="adc-tombol">@csrf<button type="submit" class="fd-btn-outline adc-bahaya">Kembalikan semua ke bawaan</button></form>
</section>
</div>
@endsection
