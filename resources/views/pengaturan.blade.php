@extends('layouts.app')
@section('galat-lokal', '1')

@section('gaya-c', '1')
@section('judul', 'Pengaturan')
@section('petunjuk', 'Profil dan keamanan akun Anda.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
<div class="pg-pengaturan">
  <div class="pg-split">
    <section class="card panel card-accent pg-anchor" id="pg-profil" aria-labelledby="pg-profil-judul">
      <div class="panel-head">
        <div>
          <h3 id="pg-profil-judul">Profil akun</h3>
          <div class="sub">Nama yang tampil bisa diubah di sini. Data dinas lain diatur oleh admin.</div>
        </div>
      </div>
      <form method="post" action="{{ route('pengaturan.profil.perbarui') }}" class="pg-profile-form">
        @csrf
        <label for="nama-profil">Nama</label>
        <input id="nama-profil" name="nama" type="text" maxlength="120" value="{{ old('nama', $pengguna->nama) }}" required autocomplete="name" aria-invalid="{{ $errors->has('nama') ? 'true' : 'false' }}" aria-describedby="nama-profil-bantu">
        <span class="adc-bantu" id="nama-profil-bantu">Tampil di tiket, catatan penanganan, dan catatan riwayat.</span>
        @error('nama')<div class="adc-galat" role="alert">{{ $message }}</div>@enderror
        <label for="zona-profil">Zona waktu tampilan</label>
        <select id="zona-profil" name="zona_waktu">@foreach (\App\Support\Zona::PILIHAN as $nama => $label)<option value="{{ $nama }}" @selected(\App\Support\Zona::nama() === $nama)>{{ $label }}</option>@endforeach</select>
        <span class="adc-bantu">Semua jam di SAS ditampilkan dalam zona ini, hanya untuk akun Anda.</span>
        @unless (auth()->user()->hanyaLihat())<button class="fd-btn fd-btn-primary" type="submit">Simpan profil</button>@endunless
      </form>
      <dl class="pg-info">
        <div class="pg-info-row"><dt>Email</dt><dd>{{ $pengguna->email }}</dd></div>
        <div class="pg-info-row"><dt>Satuan</dt><dd>{{ $pengguna->satuan?->nama }}</dd></div>
        <div class="pg-info-row"><dt>Peran</dt><dd>{{ $pengguna->penugasanAktif()->map(fn ($p) => $p->peran->nama.($p->id === $pengguna->penugasanDipakai()?->id ? ' (aktif)' : ''))->implode(', ') }}</dd></div>
      </dl>
    </section>

    <section class="card panel pg-anchor" id="pg-akun" aria-labelledby="pg-akun-judul">
      <div class="panel-head">
        <div>
          <h3 id="pg-akun-judul">Akun dan keamanan</h3>
          @php($tugasAkun = $pengguna->penugasanAktif())
          @php($dipakai = $pengguna->penugasanDipakai())
          {{-- Akun satu peran tidak perlu memilih, jadi peran tunggalnya yang aktif. --}}
          @php($aktif = $dipakai ?? ($tugasAkun->count() === 1 ? $tugasAkun->first() : null))
          <div class="sub">Peran aktif: {{ $aktif ? implode(' · ', array_unique([$aktif->peran->nama, $aktif->cakupan->nama])) : 'belum dipilih' }}</div>
          <div class="sub">{{ $tugasAkun->count() > 1 ? 'Akun ini punya '.$tugasAkun->count().' peran. Ganti untuk melihat menu dan data peran lain.' : 'Akun ini hanya punya satu peran.' }}</div>
        </div>
      </div>
      <div class="pg-actions">
        <a class="fd-btn-outline" href="/ganti-kata-sandi">Ganti kata sandi</a>
        @if ($tugasAkun->count() > 1)<a class="fd-btn-outline" href="/peran">Ganti peran aktif</a>@endif
        <form method="post" action="/keluar">@csrf<button type="submit" class="fd-btn-outline">Keluar</button></form>
      </div>
    </section>
  </div>
  {{-- Pemegang hak pengambilan manual tanpa menu Sistem (mis. Command Center) tetap punya jalan ke Ambil data sekarang dan data lama. --}}
  @if ($pengguna->punyaHak(\App\Enums\Hak::PengambilanManual) && ! $pengguna->punyaHak(\App\Enums\Hak::AdminKonfigurasi))
    <section class="card panel" aria-labelledby="pg-ambil-tautan">
      <div class="panel-head"><div><h3 id="pg-ambil-tautan">Pengambilan data</h3><div class="sub">Status sumber, Ambil data sekarang, dan Ambil data lama.</div></div>
        <a class="fd-btn-outline" href="/admin/pengambilan">Buka pengambilan data</a></div>
    </section>
  @endif
</div>
@endsection
