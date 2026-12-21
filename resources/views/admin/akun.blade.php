@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Akun')
@section('petunjuk', 'Daftar akun pengguna. Cari menurut nama atau satuan, tambah akun baru, lalu buka akun untuk mengatur peran dan aksesnya.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
@php
  $kembali = request()->only(['cari', 'satuan_id', 'status', 'page']);
  $param = array_filter(['cari' => $cari, 'satuan_id' => $filterSatuan, 'status' => $filterStatus], fn ($nilai) => $nilai !== null && $nilai !== '');
  $tautan = fn (array $ubah) => '/admin/akun'.(($q = http_build_query(array_filter(array_merge($param, $ubah), fn ($nilai) => $nilai !== null && $nilai !== ''))) ? '?'.$q : '');
  $namaSatuan = $filterSatuan ? $satuan->firstWhere('id', $filterSatuan)?->nama : null;
  $chip = [];
  if ($cari !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$cari.'”', 'hapus' => $tautan(['cari' => null])]; }
  if ($namaSatuan) { $chip[] = ['label' => 'Wilayah', 'nilai' => $namaSatuan, 'hapus' => $tautan(['satuan_id' => null])]; }
  if ($filterStatus) { $chip[] = ['label' => 'Status', 'nilai' => ucfirst($filterStatus), 'hapus' => $tautan(['status' => null])]; }
  $jumlahFilter = ($filterSatuan ? 1 : 0) + ($filterStatus ? 1 : 0);
  // Filter satuan bertingkat: Polda lalu Polres jajarannya. Satuan terpilih tetap menyaring seluruh turunannya.
  $satuanPerId = $satuan->keyBy('id');
  $poldaDari = fn ($s) => collect(explode('/', trim((string) $s->path, '/')))->map(fn ($id) => $satuanPerId->get((int) $id))->first(fn ($a) => $a?->jenis === 'polda');
  $opsiPolda = $satuan->where('jenis', 'polda')->sortBy('nama');
  $opsiPolres = $satuan->whereIn('jenis', ['polres', 'polresta', 'polrestabes'])->sortBy('nama')->map(fn ($s) => [$s, $poldaDari($s)?->id])->filter(fn ($p) => $p[1]);
  $terpilih = $filterSatuan ? $satuanPerId->get($filterSatuan) : null;
  $poldaTerpilih = $terpilih ? ($terpilih->jenis === 'polda' ? $terpilih : $poldaDari($terpilih)) : null;
  $polresTerpilih = $terpilih && in_array($terpilih->jenis, ['polres', 'polresta', 'polrestabes'], true) ? $terpilih : null;
@endphp
<div class="pg-admin-accounts adc-rapat">
{{-- Bilah alat setempat: parameter pencarian akun tetap `cari` karena dipakai tautan kembali dan redirect controller. --}}
<section class="fd-toolbar fd-card" aria-label="Cari dan saring akun">
  <form method="get" action="/admin/akun" role="search" class="fd-search-row">
    <span class="fd-search">
      <svg class="icon" aria-hidden="true" width="18" height="18"><use href="#ic-search"/></svg>
      <label for="akun-cari" class="fd-sr">Cari akun</label>
      <input id="akun-cari" type="search" name="cari" value="{{ $cari }}" maxlength="120" placeholder="Cari nama atau username…">
    </span>
    <details class="fd-filter">
      <summary class="fd-btn-outline">Filter @if ($jumlahFilter)<span class="fd-badge">{{ $jumlahFilter }}</span>@endif</summary>
      <div class="fd-filter-panel">
        <input type="hidden" name="satuan_id" id="filter-satuan" value="{{ $filterSatuan }}">
        <label for="filter-polda">Polda
          <select id="filter-polda"><option value="">Semua Polda</option>@foreach ($opsiPolda as $p)<option value="{{ $p->id }}" @selected($poldaTerpilih?->id === $p->id)>{{ $p->nama }}</option>@endforeach</select>
        </label>
        <label for="filter-polres">Polres
          <select id="filter-polres" @disabled(! $poldaTerpilih)><option value="">{{ $poldaTerpilih ? 'Semua Polres di '.$poldaTerpilih->nama : 'Pilih Polda dulu' }}</option>@foreach ($opsiPolres as [$s, $idPolda])<option value="{{ $s->id }}" data-polda="{{ $idPolda }}" @selected($polresTerpilih?->id === $s->id) @if ($poldaTerpilih?->id !== $idPolda) hidden disabled @endif>{{ $s->nama }}</option>@endforeach</select>
        </label>
        <script>
          (() => {
            const polda = document.getElementById('filter-polda'), polres = document.getElementById('filter-polres'), nilai = document.getElementById('filter-satuan');
            const simpan = () => { nilai.value = polres.value || polda.value; };
            polda.addEventListener('change', () => {
              const nama = polda.selectedOptions[0].textContent;
              polres.value = '';
              polres.disabled = !polda.value;
              polres.options[0].textContent = polda.value ? `Semua Polres di ${nama}` : 'Pilih Polda dulu';
              [...polres.options].slice(1).forEach((o) => { o.hidden = o.disabled = o.dataset.polda !== polda.value; });
              simpan();
            });
            polres.addEventListener('change', simpan);
          })();
        </script>
        <label for="filter-status">Status
          <select id="filter-status" name="status"><option value="">Semua status</option><option value="aktif" @selected($filterStatus === 'aktif')>Aktif</option><option value="nonaktif" @selected($filterStatus === 'nonaktif')>Nonaktif</option></select>
        </label>
        <button type="submit" class="fd-btn fd-btn-primary">Terapkan</button>
        @if ($jumlahFilter)<a class="fd-btn-outline" href="{{ $tautan(['satuan_id' => null, 'status' => null]) }}">Atur ulang filter</a>@endif
      </div>
    </details>
    <button type="submit" class="fd-btn fd-btn-primary fd-cari-btn">Cari</button>
  </form>
</section>

<div class="adc-hasil-baris">
  @include('partials.baris-hasil', ['jumlah' => $pengguna->total(), 'satuan' => 'akun', 'keterangan' => 'dari '.($jumlahAktif + $jumlahNonaktif).' · '.$jumlahAktif.' aktif, '.$jumlahNonaktif.' nonaktif, '.$jumlahPenugasan.' penugasan peran', 'chip' => $chip, 'hapusSemua' => '/admin/akun'])
  <a class="fd-btn fd-btn-primary" href="#tambah-akun">Tambah akun</a>
</div>

@if ($kataSandiBaru)
  <div class="adc-sandi" role="status">
    <strong>Kata sandi sementara untuk {{ $kataSandiBaru['email'] }}:</strong>
    <code>{{ $kataSandiBaru['kata_sandi'] }}</code>
    <span class="adc-bantu">Catat sekarang. Kata sandi ini tidak ditampilkan lagi. Akun wajib menggantinya saat masuk berikutnya.</span>
  </div>
@endif

<section class="card panel admin-users" aria-label="Daftar akun">
  @if ($pengguna->isEmpty())
    <p class="adc-kosong">Tidak ada akun yang cocok dengan pencarian ini.</p>
  @else
  <div class="table-wrap">
    <table class="tix adc-kartu akun-tabel">
      <thead><tr><th scope="col">Akun</th><th scope="col">Satuan</th><th scope="col">Peran dan wilayah</th><th scope="col">Status</th><th scope="col"><span class="fd-sr">Tindakan</span></th></tr></thead>
      <tbody>
      @foreach ($pengguna as $item)
        <tr>
          <td data-label="Akun"><strong>{{ trim($item->pangkat.' '.$item->nama) }}</strong><span class="akun-meta">{{ $item->email }}</span>@if ($item->nrp)<span class="akun-meta">NRP {{ $item->nrp }}</span>@endif<span class="akun-meta akun-satuan-mini">{{ $item->satuan?->nama }}</span></td>
          <td data-label="Satuan">{{ $item->satuan?->nama }}</td>
          <td data-label="Peran dan wilayah">
            <div class="akun-peran">
            @forelse ($item->penugasanPeran as $tugas)
              @php($selesai = $tugas->berlaku_sampai && $tugas->berlaku_sampai->isPast())
              <span class="akun-chip {{ $selesai ? 'selesai' : '' }}" title="{{ $tugas->peran->nama }} · {{ $tugas->cakupan->nama }}{{ $selesai ? ' · Berakhir' : '' }}">{{ $tugas->peran->nama }} · {{ $tugas->cakupan->nama }}{{ $selesai ? ' · Berakhir' : '' }}</span>
            @empty <span class="sub">Belum ada peran</span>@endforelse
            </div>
          </td>
          <td data-label="Status"><span class="adc-status {{ $item->aktif ? 'is-ok' : 'is-off' }}">{{ $item->aktif ? 'Aktif' : 'Nonaktif' }}</span></td>
          <td><a class="fd-btn-outline" aria-label="Atur akun dan akses untuk {{ $item->nama }}" href="{{ url()->query('/admin/hak-akses/akun/'.$item->id, $kembali) }}">Atur akun &amp; akses</a></td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
  @endif
  {{ $pengguna->withQueryString()->links() }}
</section>

<details class="card panel" id="tambah-akun" @if ($errors->any()) open @endif>
  <summary class="panel-head"><h3>Tambah akun</h3></summary>
  <p class="sub">Akun baru langsung aktif dengan satu peran. Peran lain dan pengecualian hak diatur setelah akun dibuat. Pilihan satuan dikelola di <a href="/admin/satuan">Master Data</a>.</p>
  <form method="post" action="/admin/akun" class="adc-form is-dua">
    @csrf
    <label class="adc-field">Nama lengkap
      <input name="nama" value="{{ old('nama') }}" autocomplete="name" required aria-invalid="{{ $errors->has('nama') ? 'true' : 'false' }}">
      <span class="adc-bantu">Tampil di tiket, catatan riwayat, dan daftar personel.</span>
      @error('nama')<span class="adc-galat">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Pangkat
      <input name="pangkat" value="{{ old('pangkat') }}" list="pangkat-pilihan" maxlength="60" placeholder="Contoh: AKP">
      @include('admin._pangkat-pilihan')
      @error('pangkat')<span class="adc-galat">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Username
      <input name="email" type="email" value="{{ old('email') }}" autocomplete="email" required aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}">
      <span class="adc-bantu">Dipakai untuk masuk. Tidak boleh sama dengan akun lain.</span>
      @error('email')<span class="adc-galat">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Satuan
      <select id="buat-satuan" name="satuan_id" data-cari="Cari satuan" required aria-invalid="{{ $errors->has('satuan_id') ? 'true' : 'false' }}">
        <option value="" disabled {{ old('satuan_id') === null ? 'selected' : '' }}>Pilih satuan</option>
        @foreach ($satuan->where('aktif', true)->whereNotIn('jenis', \App\Services\Tiket\TiketService::JENIS_POLRES)->sortBy('nama') as $item)
          <option value="{{ $item->id }}" {{ old('satuan_id') == $item->id ? 'selected' : '' }}>{{ $item->nama }} ({{ $item->jenis }}) · {{ $item->kode }}</option>
        @endforeach
      </select>
      <span class="adc-bantu">Satuan ini juga jadi wilayah data untuk peran pertamanya. Polres tidak tampil di sini karena Polres tidak punya akun.</span>
      @error('satuan_id')<span class="adc-galat">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Peran
      <select id="buat-peran" name="kode_peran" data-cari="Cari peran" required aria-invalid="{{ $errors->has('kode_peran') ? 'true' : 'false' }}">
        <option value="" disabled {{ old('kode_peran') === null ? 'selected' : '' }}>Pilih peran</option>
        @foreach ($peran as $p)
          <option value="{{ $p->kode }}" {{ old('kode_peran') === $p->kode ? 'selected' : '' }}>{{ $p->nama }}</option>
        @endforeach
      </select>
      <span class="adc-bantu">Menentukan menu dan tindakan yang boleh dilakukan.</span>
      @error('kode_peran')<span class="adc-galat">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Kata sandi awal (boleh kosong)
      <input name="password" type="password" autocomplete="new-password" minlength="10" maxlength="72" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" aria-describedby="kata-sandi-awal-petunjuk">
      <span id="kata-sandi-awal-petunjuk" class="adc-bantu">Minimal 10 karakter. Kosongkan agar sistem membuat kata sandi otomatis. Pengguna wajib menggantinya saat masuk pertama kali.</span>
      @error('password')<span class="adc-galat">{{ $message }}</span>@enderror
    </label>
    <label class="adc-field">Ulangi kata sandi awal
      <input name="password_confirmation" type="password" autocomplete="new-password" minlength="10" maxlength="72">
    </label>
    <div class="adc-tombol adc-field is-penuh"><button type="submit" class="fd-btn fd-btn-primary">Buat akun</button></div>
  </form>
</details>
</div>
<script>
// Dalam fungsi: skrip ini jalan lagi tiap isi halaman ditukar (ganti-isi.js), dan const di tingkat atas tidak boleh dideklarasikan dua kali.
(() => {
const tambahAkun = document.getElementById('tambah-akun');
if (tambahAkun) {
  if (location.hash === '#tambah-akun') tambahAkun.open = true;
  document.querySelector('a[href="#tambah-akun"]')?.addEventListener('click', (e) => {
    e.preventDefault();
    tambahAkun.open = true;
    history.replaceState(null, '', '#tambah-akun');
    tambahAkun.scrollIntoView({ behavior: 'smooth', block: 'start' });
    tambahAkun.querySelector('input[name="nama"]')?.focus({ preventScroll: true });
  });
}
})();
</script>
@endsection
