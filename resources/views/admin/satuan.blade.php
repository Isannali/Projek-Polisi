@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Master Data')
@section('petunjuk', 'Data satuan dan wilayah (Polda dan Polres) yang digunakan untuk akun, cakupan wilayah peran, serta tujuan tiket.'.($superAdmin ? ' Pengaturan pemantauan tersedia di menu Sistem.' : ''))

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
<div class="pg-admin-units adc-rapat">
  @php
    $lingkup = $superAdmin ? \App\Models\Satuan::query() : app(\App\Services\Wilayah\CakupanTiket::class)->satuan(auth()->user());
    // Kedua hitungan memakai himpunan yang sama (Polda dan Polres dalam cakupan), supaya angka perlu-dicek tidak melebihi totalnya.
    // Selama wilayah pengambilan belum SEMUA, hitungan tingkat Mabes hanya Polda dan jajaran Polda di wilayah itu: Polres daerah lain belum dioperasikan.
    $wilayahAmbil = app(\App\Services\Konfigurasi\ParameterService::class)->wilayahPengambilan();
    $idWilayah = $wilayahAmbil !== null && (clone $lingkup)->where('jenis', 'mabes')->exists()
      ? \App\Models\Satuan::where('jenis', 'polda')->whereIn('kode', $wilayahAmbil)->pluck('id')->all() : [];
    $tingkatPiket = (clone $lingkup)->whereIn('jenis', ['polda', 'polres', 'polresta', 'polrestabes'])
      // Polda yang dipilih diperiksa utuh, termasuk bila belum masuk wilayah pengambilan.
      ->when($idWilayah && ! $poldaSaring, fn ($q) => $q->where(fn ($w) => $w->where('jenis', 'polda')->orWhereIn('parent_id', $idWilayah)))
      ->when($poldaSaring, fn ($q, $p) => $q->denganTurunan($p))->when($jenisSaring, fn ($q, $j) => $q->where('jenis', $j));
    $jumlahWa = (clone $tingkatPiket)->tanpaWaPiket()->count();
    $totalWa = (clone $tingkatPiket)->count();
    $jumlahAlamat = (clone $tingkatPiket)->alamatPerluDicek()->count();
    $kurang = in_array(request('kurang'), ['wa', 'alamat'], true) ? request('kurang') : null;
    // Filter kekurangan menelusuri seluruh cakupan (bukan hanya halaman ini), 30 per halaman seperti daftar biasa.
    $baris = $kurang
      ? (clone $tingkatPiket)->with(['induk:id,nama', 'kontak', 'akunMedsos'])->orderBy('path')->orderBy('nama')
          ->when($kurang === 'wa', fn ($q) => $q->tanpaWaPiket(), fn ($q) => $q->alamatPerluDicek())
          ->when($kata !== '', fn ($q) => $q->where(fn ($w) => $w->where('nama', 'like', "%{$kata}%")->orWhere('kode', 'like', "%{$kata}%")))
          ->paginate(30)->withQueryString()
      : $satuan;
    $labelKurang = ['wa' => 'Belum punya WA piket', 'alamat' => 'Alamat perlu dicek'];
    $chip = [];
    if ($kata !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$kata.'”', 'hapus' => request()->fullUrlWithQuery(['cari' => null, 'page' => null])]; }
    if ($poldaSaring) { $chip[] = ['label' => 'Polda', 'nilai' => $poldaSaring->nama, 'hapus' => request()->fullUrlWithQuery(['polda' => null, 'page' => null])]; }
    if ($jenisSaring) { $chip[] = ['label' => 'Kesatuan', 'nilai' => \App\Models\Satuan::labelJenis($jenisSaring), 'hapus' => request()->fullUrlWithQuery(['jenis' => null, 'page' => null])]; }
    if ($kurang) { $chip[] = ['label' => 'Kelengkapan', 'nilai' => $labelKurang[$kurang], 'hapus' => request()->fullUrlWithQuery(['kurang' => null, 'page' => null])]; }
  @endphp
  {{-- Bilah alat setempat: parameter pencarian satuan tetap `cari`. --}}
  <section class="fd-toolbar fd-card" aria-label="Cari satuan">
    <form method="get" action="/admin/satuan" role="search" class="fd-search-row">
      @if ($kurang)<input type="hidden" name="kurang" value="{{ $kurang }}">@endif
      <span class="fd-search">
        <svg class="icon" aria-hidden="true" width="18" height="18"><use href="#ic-search"/></svg>
        <label for="cari-satuan" class="fd-sr">Cari nama atau kode satuan</label>
        <input id="cari-satuan" type="search" name="cari" value="{{ $kata }}" maxlength="120" placeholder="Cari nama atau kode satuan…">
      </span>
      @if ($poldaPilihan->count() > 1)
        <label for="saring-polda" class="fd-sr">Polda</label>
        <select id="saring-polda" name="polda" class="fd-select" data-cari="Cari Polda" onchange="this.form.requestSubmit()"><option value="">Semua Polda</option>@foreach ($poldaPilihan as $p)<option value="{{ $p->id }}" @selected($poldaSaring?->id === $p->id)>{{ $p->nama }}</option>@endforeach</select>
      @endif
      <label for="saring-jenis" class="fd-sr">Kesatuan</label>
      <select id="saring-jenis" name="jenis" class="fd-select" onchange="this.form.requestSubmit()"><option value="">Semua kesatuan</option>@foreach (['polda', 'polres', 'polresta', 'polrestabes', 'polsek', \App\Models\Satuan::INSTANSI] as $j)<option value="{{ $j }}" @selected($jenisSaring === $j)>{{ \App\Models\Satuan::labelJenis($j) }}</option>@endforeach</select>
      <button type="submit" class="fd-btn fd-btn-primary fd-cari-btn">Cari</button>
    </form>
    <div class="fd-pill-row">
      <nav class="fd-pills" aria-label="Kelengkapan data satuan">
        <span class="fd-pill-label">Cek data</span>
        <a class="fd-pill{{ $kurang ? '' : ' is-aktif' }}" href="{{ request()->fullUrlWithQuery(['kurang' => null, 'page' => null]) }}" @unless($kurang) aria-current="true" @endunless>Semua</a>
        <a class="fd-pill{{ $kurang === 'wa' ? ' is-aktif' : '' }}" href="{{ request()->fullUrlWithQuery(['kurang' => $kurang === 'wa' ? null : 'wa', 'page' => null]) }}" @if($kurang === 'wa') aria-current="true" @endif><b>{{ $jumlahWa }}</b> belum punya nomor WA piket</a>
        <a class="fd-pill{{ $kurang === 'alamat' ? ' is-aktif' : '' }}" href="{{ request()->fullUrlWithQuery(['kurang' => $kurang === 'alamat' ? null : 'alamat', 'page' => null]) }}" @if($kurang === 'alamat') aria-current="true" @endif><b>{{ $jumlahAlamat }}</b> alamat perlu dicek</a>
      </nav>
      <span class="sub unit-dari">dari {{ $totalWa }} Polda dan Polres</span>
    </div>
    @if ($idWilayah && ! $poldaSaring)<p class="sub">Yang dihitung adalah semua Polda, ditambah Polres di wilayah pengambilan data ({{ count($idWilayah) }} Polda). Polres daerah lain ikut dihitung setelah wilayahnya ditambahkan di Sistem › Pengambilan data.</p>@endif
  </section>

  @include('partials.baris-hasil', ['jumlah' => $baris->total(), 'satuan' => 'satuan', 'keterangan' => $kurang ? 'perlu dilengkapi' : 'dalam wilayah Anda', 'chip' => $chip, 'hapusSemua' => '/admin/satuan'])

  <div>
    <section class="card panel" aria-label="Daftar satuan">
      <div class="unit-kepala"><p class="sub">Pilih nama satuan untuk mengubah alamat atau nomor WhatsApp piket.</p>@if ($jenisInduk)<button type="button" class="fd-btn fd-btn-primary" data-unit-dialog="tambah-satuan-dialog" aria-haspopup="dialog">+ Tambah satuan</button>@endif</div>
      <div class="table-wrap"><table class="tix adc-kartu tbl-satuan">
        <thead><tr><th scope="col">Satuan</th><th scope="col">Kesatuan</th><th scope="col">Kode</th><th scope="col">Induk</th><th scope="col">WhatsApp piket</th><th scope="col">Akun medsos</th><th scope="col"><span class="fd-sr">Ubah</span></th></tr></thead>
        <tbody>@forelse ($baris as $item)
          <tr class="unit-row" data-unit-dialog="edit-satuan-{{ $item->id }}"><td><button type="button" class="unit-name" data-unit-dialog="edit-satuan-{{ $item->id }}" aria-haspopup="dialog" title="Lihat detail dan ubah telepon">{{ $item->nama }}</button>@unless ($item->aktif) <span class="adc-status is-off">Nonaktif</span>@endunless @if (filled($item->alamat))<span class="unit-alamat" title="{{ $item->alamat }}">{{ $item->alamat }}</span>@endif @if ($item->alamatPerluDicek()) <span class="adc-status unit-cek">Alamat perlu dicek</span>@endif</td><td data-label="Kesatuan"><span class="jenis-chip">{{ \App\Models\Satuan::labelJenis($item->jenis) }}</span></td><td data-label="Kode"><code>{{ $item->kode }}</code></td><td data-label="Induk">{{ $item->induk?->nama ?? 'Tidak ada' }}</td>@php($tanpaWa = in_array($item->jenis, ['polda', 'polres', 'polresta', 'polrestabes'], true) && blank($item->telepon))
            <td data-label="WhatsApp piket">@php($utama = $item->kontak->firstWhere('utama', true))@if ($item->nomorWa())@if ($utama?->label())<span class="unit-wa-nama">{{ $utama->label() }}</span>@endif<a href="https://wa.me/{{ $item->nomorWa() }}" target="_blank" rel="noopener noreferrer">{{ $item->telepon }}</a>@if ($item->kontak->count() > 1)<span class="unit-akun is-lagi" title="{{ $item->kontak->where('id', '!=', $utama?->id)->map(fn ($k) => trim(($k->label() ?? 'Tanpa nama').' · '.$k->telepon))->join(', ') }}">+{{ $item->kontak->count() - 1 }}</span>@endif @elseif ($tanpaWa)<span class="adc-status is-off">WA piket belum diisi</span>@else<span class="sub">Belum diisi</span>@endif</td>
            <td data-label="Akun medsos"><span class="unit-akun-daftar">@forelse ($item->akunMedsos->take(2) as $akun)<span class="unit-akun" title="{{ \App\Enums\Platform::label($akun->platform).' @'.$akun->handle }}"><img src="/assets/img/platforms/{{ $akun->platform }}.svg" alt="{{ \App\Enums\Platform::label($akun->platform) }}" width="16" height="16"><span class="unit-akun-nama">{{ '@'.$akun->handle }}</span></span>@empty<span class="sub">Belum ada</span>@endforelse @if ($item->akunMedsos->count() > 2)<span class="unit-akun is-lagi" title="{{ $item->akunMedsos->skip(2)->map(fn ($a) => \App\Enums\Platform::label($a->platform).' @'.$a->handle)->join(', ') }}">+{{ $item->akunMedsos->count() - 2 }}</span>@endif</span></td>
            <td><button type="button" class="fd-btn-outline" data-unit-dialog="edit-satuan-{{ $item->id }}" aria-haspopup="dialog">Ubah</button></td></tr>
        @empty<tr><td colspan="7">Tidak ada satuan yang cocok.</td></tr>@endforelse</tbody>
      </table></div>
      @php($bukaSatuan = session('buka_satuan'))
      @php($isianSatuan = (array) session('isian_satuan', []))
      @php($galatUbah = $errors->getBag('ubahSatuan'))
      @php($galatKontak = $errors->getBag('kontakSatuan'))
      @php($galatAkun = $errors->getBag('akunSatuan'))
      @foreach ($baris as $item)
        @php($dibuka = (int) $bukaSatuan === $item->id)
        @php($isi = fn ($kolom) => $dibuka && array_key_exists($kolom, $isianSatuan) ? $isianSatuan[$kolom] : $item->{$kolom})
        <dialog class="unit-edit-dialog" id="edit-satuan-{{ $item->id }}" aria-labelledby="edit-satuan-title-{{ $item->id }}">
          <div class="unit-edit-content">
            <div class="unit-edit-heading"><div><h3 id="edit-satuan-title-{{ $item->id }}">Ubah {{ $item->nama }}</h3><p class="adc-bantu">Perbarui alamat dan kontak WhatsApp.</p></div><button type="button" class="fd-btn-outline" data-close-unit-dialog aria-label="Tutup">Tutup</button></div>
            <form method="post" action="{{ route('admin.satuan.ubah', $item->id) }}" class="adc-form">
              @csrf
              <label class="adc-field">Nama<input name="nama" value="{{ $isi('nama') }}" maxlength="120" required><span class="adc-bantu">Tampil di tiket, daftar akun, dan peta.</span>@if ($dibuka)@foreach ($galatUbah->get('nama') as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif</label>
              @if ($superAdmin && ! in_array($item->jenis, ['mabes', 'polda'], true))
              <label class="adc-field">Kode<input name="kode" value="{{ $isi('kode') }}" maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9_-]*" required><span class="adc-bantu">Huruf besar, angka, tanda hubung. Kode dipakai laporan dan pencarian. Ubah hanya bila salah ketik.</span>@if ($dibuka)@foreach ($galatUbah->get('kode') as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif</label>
              @endif
              <label class="adc-field">Alamat<input name="alamat" value="{{ $isi('alamat') }}" maxlength="255"><span class="adc-bantu">Alamat kantor, tampil di link penanganan tiket.</span>@if ($dibuka)@foreach ($galatUbah->get('alamat') as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif</label>
              @if ($dibuka)@foreach ($galatUbah->get('lintang') as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif
              <div class="adc-tombol"><button class="fd-btn fd-btn-primary">Simpan perubahan</button></div>
            </form>
            @php($barisKontak = $dibuka && $galatKontak->any() ? (array) ($isianSatuan['kontak'] ?? []) : $item->kontak->keyBy('id')->map(fn ($k) => ['id' => $k->id, 'nama' => $k->nama, 'bagian' => $k->bagian, 'telepon' => $k->telepon])->all())
            @php($kunciUtama = ($dibuka && $galatKontak->any() ? ($isianSatuan['utama'] ?? null) : $item->kontak->firstWhere('utama', true)?->id) ?: array_key_first($barisKontak))
            <details class="adc-form unit-lain" @if (($dibuka && $galatKontak->any()) || ($item->kontak->isEmpty() && in_array($item->jenis, ['polda', 'polres', 'polresta', 'polrestabes'], true))) open @endif>
              <summary>Kontak WhatsApp{{ $item->kontak->isNotEmpty() ? ' ('.$item->kontak->count().')' : '' }}</summary>
              <p class="adc-bantu">Nomor bertanda Piket menerima link penanganan tiket. Kontak lain tampil sebagai pilihan nomor WhatsApp saat tiket diteruskan ke satuan ini. Contoh nomor: 0812 3456 7890.</p>
              @if ($item->teleponKantorReferensi())<p class="adc-bantu">Telepon kantor (hanya catatan, bukan WA): {{ $item->teleponKantorReferensi() }}</p>@endif
              @if ($dibuka)@foreach ($galatKontak->get('kontak') as $pesan)<span class="adc-galat" role="alert">{{ $pesan }}</span>@endforeach @endif
              <form method="post" action="{{ route('admin.satuan.kontak', $item->id) }}" class="adc-form">
                @csrf
                <div class="kontak-daftar" data-kontak-daftar>
                  @foreach ($barisKontak as $i => $k)
                    @include('admin._baris-kontak', ['i' => $i, 'k' => $k, 'utama' => $kunciUtama, 'galat' => $dibuka ? $galatKontak : null])
                  @endforeach
                </div>
                <p class="adc-bantu kontak-kosong">Belum ada kontak. Tekan Tambah kontak.</p>
                <template data-kontak-baris>@include('admin._baris-kontak', ['i' => '__i__', 'k' => [], 'utama' => null, 'galat' => null])</template>
                <div class="adc-tombol"><button type="button" class="fd-btn-outline" data-kontak-tambah>+ Tambah kontak</button><button class="fd-btn fd-btn-primary">Simpan kontak</button></div>
              </form>
            </details>
            <details class="adc-form unit-lain" @if ($dibuka && $galatAkun->any()) open @endif>
              <summary>Akun media sosial{{ $item->akunMedsos->isNotEmpty() ? ' ('.$item->akunMedsos->count().')' : '' }}</summary>
              <p class="adc-bantu">Postingan yang menyebut akun ini ikut ditarik dan dikaitkan ke satuan ini.</p>
              @php($barisAkun = $dibuka && $galatAkun->any() ? (array) ($isianSatuan['akun'] ?? []) : $item->akunMedsos->map(fn ($a) => ['platform' => $a->platform, 'handle' => $a->handle])->all())
              <form method="post" action="{{ route('admin.satuan.akun', $item->id) }}" class="adc-form">
                @csrf
                <div class="akun-daftar" data-akun-daftar>
                  @foreach ($barisAkun as $i => $a)
                    @include('admin._baris-akun', ['i' => $i, 'a' => $a, 'galat' => $dibuka ? $galatAkun : null])
                  @endforeach
                </div>
                <p class="adc-bantu akun-kosong">Belum ada akun. Tekan Tambah akun.</p>
                <template data-akun-baris>@include('admin._baris-akun', ['i' => '__i__', 'a' => ['platform' => 'instagram', 'handle' => ''], 'galat' => null])</template>
                <div class="adc-tombol"><button type="button" class="fd-btn-outline" data-akun-tambah>+ Tambah akun</button><button class="fd-btn fd-btn-primary">Simpan akun</button></div>
              </form>
            </details>
            @if ($superAdmin && $item->jenis !== 'mabes')
            <form method="post" action="{{ route('admin.satuan.aktif', $item->id) }}" class="adc-form" @if ($item->aktif) onsubmit="return confirm('Nonaktifkan {{ e($item->nama) }}? Satuan ini tidak bisa dipilih lagi untuk akun, induk, atau tujuan tiket baru.')" @endif>
              @csrf
              <h4>Status satuan</h4>
              <p class="adc-bantu">{{ $item->aktif ? 'Satuan aktif.' : 'Satuan nonaktif: tidak muncul sebagai pilihan baru.' }}</p>
              <input type="hidden" name="aktif" value="{{ $item->aktif ? 0 : 1 }}">
              <div class="adc-tombol"><button class="fd-btn-outline {{ $item->aktif ? 'adc-bahaya' : '' }}">{{ $item->aktif ? 'Nonaktifkan satuan' : 'Aktifkan satuan' }}</button></div>
            </form>
            @endif
          </div>
        </dialog>
      @endforeach
      {{ $baris->links('vendor.pagination.master-data') }}
    </section>
    @if ($jenisInduk)
    <dialog class="unit-edit-dialog" id="tambah-satuan-dialog" aria-labelledby="tambah-satuan">
      <div class="unit-edit-content">
        <div class="unit-edit-heading"><div><h3 id="tambah-satuan">Tambah satuan</h3><p class="adc-bantu">Satuan baru langsung bisa dipilih untuk akun dan tujuan tiket.</p></div><button type="button" class="fd-btn-outline" data-close-unit-dialog aria-label="Tutup">Tutup</button></div>
        <form method="post" action="{{ route('admin.satuan.buat') }}" class="adc-form">
          @csrf
          <label class="adc-field">Kesatuan<select name="jenis" id="jenis-satuan" required>
            <option value="" disabled @selected(! old('jenis'))>Pilih kesatuan</option>
            @foreach (array_keys($jenisInduk) as $jenis)<option value="{{ $jenis }}" @selected(old('jenis') === $jenis)>{{ \App\Models\Satuan::labelJenis($jenis) }}</option>@endforeach
          </select>@error('jenis')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror</label>
          <label class="adc-field">Di bawah<select name="parent_id" id="induk-satuan" data-cari="Cari induk" required><option value="" disabled @selected(! old('parent_id'))>Pilih kesatuan dulu</option>
            @foreach ($indukPilihan as $induk)<option value="{{ $induk->id }}" data-jenis="{{ $induk->jenis }}" @selected(old('parent_id') == $induk->id)>{{ $induk->nama }}</option>@endforeach
          </select>@error('parent_id')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror</label>
          <label class="adc-field">Nama<input name="nama" id="nama-satuan" value="{{ old('nama') }}" maxlength="120" required placeholder="Misalnya Polres Aceh Besar">@error('nama')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror</label>
          <label class="adc-field">Kode<input name="kode" id="kode-satuan" value="{{ old('kode') }}" maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9_-]*" required><span class="adc-bantu">Terisi otomatis dari nama. Ubah hanya bila sudah dipakai.</span>@error('kode')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror</label>
          <label class="adc-field">Nomor WhatsApp piket<input name="telepon" type="tel" inputmode="tel" value="{{ old('telepon') }}" maxlength="20" placeholder="Contoh: 0812 3456 7890" required><span class="adc-bantu">Wajib diisi. Link penanganan tiket dikirim lewat WhatsApp ke nomor ini.</span>@error('telepon')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror</label>
          <label class="adc-field">Nama kontak (boleh kosong)<input name="nama_kontak" value="{{ old('nama_kontak') }}" maxlength="80" placeholder="Contoh: Bripda Angga">@error('nama_kontak')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror</label>
          <label class="adc-field">Alamat kantor (boleh kosong)<input name="alamat" value="{{ old('alamat') }}" maxlength="255">@error('alamat')<span class="adc-galat" role="alert">{{ $message }}</span>@enderror</label>
          {{-- Galat lain (mis. koordinat) yang tidak punya kolom sendiri. --}}
          @foreach (collect($errors->getMessages())->except(['jenis', 'nama', 'kode', 'parent_id', 'alamat', 'telepon', 'nama_kontak'])->flatten() as $error)<div role="alert" class="adc-galat">{{ $error }}</div>@endforeach
          <div class="adc-tombol"><button class="fd-btn fd-btn-primary">Simpan satuan</button></div>
        </form>
      </div>
    </dialog>
    @endif
  </div>
</div>
<script>
(() => {
  // Skrip ini jalan lagi tiap isi halaman ditukar (ganti-isi.js); pendengar di document cukup sekali, kalau tidak "Tambah akun" menambah dua baris.
  if (!window.satuanKlikTerpasang) document.addEventListener('click', event => {
    if (event.target.closest('a')) return;
    const opener = event.target.closest('[data-unit-dialog]');
    const closer = event.target.closest('[data-close-unit-dialog]');
    if (opener && !event.target.closest('dialog')) document.getElementById(opener.dataset.unitDialog)?.showModal();
    if (closer) closer.closest('dialog')?.close();
    if (event.target instanceof HTMLDialogElement && event.target.classList.contains('unit-edit-dialog')) event.target.close();
    // Akun media sosial: baris ditambah atau dibuang di layar, disimpan bersama dengan Simpan akun.
    const tambahAkun = event.target.closest('[data-akun-tambah]');
    if (tambahAkun) {
      const form = tambahAkun.closest('form');
      form.querySelector('[data-akun-daftar]').insertAdjacentHTML('beforeend', form.querySelector('template[data-akun-baris]').innerHTML.replaceAll('__i__', 'b' + Date.now()));
      form.querySelector('[data-akun-daftar]').lastElementChild.querySelector('input').focus();
    }
    event.target.closest('[data-akun-hapus]')?.closest('.akun-baris').remove();
    // Kontak WhatsApp: sama seperti akun; baris baru yang pertama otomatis jadi Piket bila belum ada yang dipilih.
    const tambahKontak = event.target.closest('[data-kontak-tambah]');
    if (tambahKontak) {
      const form = tambahKontak.closest('form'), daftar = form.querySelector('[data-kontak-daftar]');
      daftar.insertAdjacentHTML('beforeend', form.querySelector('template[data-kontak-baris]').innerHTML.replaceAll('__i__', 'b' + Date.now()));
      if (!daftar.querySelector('input[name="utama"]:checked')) daftar.lastElementChild.querySelector('input[name="utama"]').checked = true;
      daftar.lastElementChild.querySelector('input[name$="[nama]"]').focus();
    }
    const hapusKontak = event.target.closest('[data-kontak-hapus]');
    if (hapusKontak) {
      const daftar = hapusKontak.closest('[data-kontak-daftar]');
      hapusKontak.closest('.kontak-baris').remove();
      if (!daftar.querySelector('input[name="utama"]:checked')) { const r = daftar.querySelector('input[name="utama"]'); if (r) r.checked = true; }
    }
  });
  window.satuanKlikTerpasang = true;
  @if ($bukaSatuan = session('buka_satuan'))document.getElementById(@js('edit-satuan-'.$bukaSatuan))?.showModal();@endif
  @if ($errors->getBag('default')->any())document.getElementById('tambah-satuan-dialog')?.showModal();@endif
  const jenis = document.getElementById('jenis-satuan');
  const induk = document.getElementById('induk-satuan');
  if (!jenis) return;
  // Kode mengikuti nama sampai diketik sendiri, mis. "Polres Aceh Besar" menjadi POLRES-ACEH-BESAR.
  const nama = document.getElementById('nama-satuan'), kode = document.getElementById('kode-satuan');
  let kodeSendiri = kode.value !== '';
  kode.addEventListener('input', () => { kodeSendiri = kode.value !== ''; });
  nama.addEventListener('input', () => { if (!kodeSendiri) kode.value = nama.value.toUpperCase().replace(/[^A-Z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 20).replace(/-+$/, ''); });
  const pilihanInduk = @js($jenisInduk);
  const saring = () => {
    induk.required = true;
    for (const pilihan of [...induk.options].slice(1)) pilihan.hidden = !(pilihanInduk[jenis.value] || []).includes(pilihan.dataset.jenis);
    if (induk.selectedOptions[0]?.hidden) induk.value = '';
    induk.dispatchEvent(new Event('change'));
  };
  jenis.addEventListener('change', saring);
  saring();
})();
</script>
@endsection
