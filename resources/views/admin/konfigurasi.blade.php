@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Kata kunci')
@section('petunjuk', 'Kata kunci menentukan konten yang diambil. Kategori menentukan pengelompokan topiknya.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
<div class="pg-admin-config adc-rapat">
  @if ($errors->any())
    <div class="callout bad config-errors" role="alert">{{ $errors->first() }}</div>
  @endif
  @php
    $maksAktif = (int) config('ews.kata_kunci_maks_aktif');
    $jumlahAktif = $kataKunci->where('aktif', true)->count();
    $penuh = $jumlahAktif >= $maksAktif;
    // Kata yang paling pantas diganti lebih dulu: terlalu umum (berisik), lalu sepi, lalu postingan paling sedikit.
    $urutGanti = $penuh ? $kataKunci->where('aktif', true)->sortBy(fn ($k) => [['berisik' => 0, 'sepi' => 1][$kesehatan[$k->id]['status'] ?? ''] ?? 2, $kesehatan[$k->id]['postingan'] ?? 0, $k->id])->values() : collect();
  @endphp
  <div class="admin-config-grid adc-rapat">
    <section class="card panel config-keywords" aria-labelledby="judul-kata-kunci">
      @php
        $hitung = collect($kesehatan)->only($kataKunci->pluck('id')->all())->countBy('status');
        $namaStatus = ['bekerja' => 'bekerja', 'sepi' => 'sepi', 'berisik' => 'terlalu umum', 'baru' => 'baru'];
      @endphp
      <div class="panel-head">
        <div>
          <h3 id="judul-kata-kunci">Kata kunci</h3>
          <p class="sub" id="ringkasan-kesehatan"><strong>{{ $jumlahAktif }} dari {{ $maksAktif }} kata kunci aktif.</strong>@if ($penuh) Batas sudah penuh. Nonaktifkan satu kata dulu sebelum menambah kata baru.@endif</p>
          <p class="sub config-keyword-ket"><b>Kata</b> = yang dicari · <b>Kategori</b> = pengelompokan hasil.</p>
        </div>
      </div>
      <details class="config-lipat" id="lipat-kata-kunci" @if ($errors->any()) open @endif>
      <summary class="fd-btn-outline">Lihat daftar kata kunci</summary>
      <div class="config-keyword-toolbar" id="alat-kata-kunci" hidden>
        <label class="config-keyword-search">Cari kata kunci<input id="cari-kata-kunci" type="search" placeholder="Cari kata atau kategori" autocomplete="off"></label>
        <span id="jumlah-kata-kunci" class="config-keyword-count" aria-live="polite"></span>
        <button class="fd-btn-outline" id="tambah-kata-kunci" type="button">Tambah kata</button>
        <div class="config-keyword-status" role="group" aria-label="Saring menurut keadaan">
          <button type="button" class="fd-pill is-aktif" aria-pressed="true" data-saring-status="semua">Semua</button>
          @foreach ($namaStatus as $kode => $nama)<button type="button" class="fd-pill" aria-pressed="false" data-saring-status="{{ $kode }}"><b>{{ $hitung[$kode] ?? 0 }}</b> {{ $nama }}</button>@endforeach
        </div>
      </div>
      <form method="post" action="/admin/konfigurasi/kata-kunci" class="admin-config-form config-keyword-form adc-rapat">
        @csrf
        <input type="hidden" id="cfg-kata" name="baris" value="">
        <div class="config-keyword-table-wrap">
          <table class="config-keyword-table">
            <thead><tr><th scope="col">Kelompok</th><th scope="col">Kata</th><th scope="col">Kategori</th><th scope="col">Status</th></tr></thead>
            <tbody id="daftar-kata-kunci">
              @php
                // Dikelompokkan per kategori (Revisi QC REV-06), urut seperti pilihan kategori; kategori di luar dua belas di belakang.
                $urutKat = array_flip(array_keys($pilihanKategori));
                $grupKata = $kataKunci->groupBy('topik')->sortBy(fn ($g, $kode) => [$urutKat[$kode] ?? 99, \App\Support\Kategori::label($kode, 'Umum')]);
              @endphp
              @foreach ($grupKata as $kodeKat => $isiGrup)
                <tr class="config-keyword-grup" data-grup="{{ $kodeKat }}"><th scope="colgroup" colspan="4">{{ \App\Support\Kategori::label($kodeKat, 'Umum') }} <span>· {{ $isiGrup->count() }} kata</span>@if ($jenisGrup = \App\Support\Kategori::jenisLabel($kodeKat))<small>{{ $jenisGrup }}</small>@endif</th></tr>
              @foreach ($isiGrup->sortBy('kata') as $item)
                  <tr data-keyword-row data-grup="{{ $kodeKat }}" data-status="{{ $kesehatan[$item->id]['status'] ?? '' }}">
                    <td data-label="Kelompok"><input type="hidden" data-field="kelompok" value="{{ $item->kelompok }}">{{ ucfirst($item->kelompok) }}</td>
                    <td data-label="Kata"><input type="hidden" data-field="kata" value="{{ $item->kata }}"><strong>{{ $item->kata }}</strong>
                      @php $h = $kesehatan[$item->id] ?? null; @endphp
                      @if ($h)
                        <br>@if ($h['status'] === 'nonaktif')<small class="fd-muted">Nonaktif</small>@else<span class="adc-status {{ ['bekerja' => 'is-ok', 'sepi' => 'is-off', 'berisik' => 'is-off', 'baru' => 'is-info'][$h['status']] }}">{{ ucfirst($namaStatus[$h['status']] ?? $h['status']) }}</span>@endif
                        <small class="fd-muted">7 hari: {{ $h['postingan'] }} postingan · {{ $h['alert'] }} sentimen · terakhir {{ $h['terakhir'] ? \App\Support\Zona::waktu($h['terakhir'], 'j M H.i') : 'belum pernah' }}@if ($h['saran']) · {{ $h['saran'] }}@endif</small>
                      @endif</td>
                    <td data-label="Kategori"><label class="sr-only" for="kata-topik-{{ $item->id }}">Kategori {{ $item->kata }}</label><select id="kata-topik-{{ $item->id }}" data-field="topik" disabled>@unless (isset($pilihanKategori[$item->topik]))<option value="{{ $item->topik }}" selected>{{ \App\Support\Kategori::label($item->topik, 'Umum') }}</option>@endunless @foreach ($pilihanKategori as $kode => $kat)<option value="{{ $kode }}" @selected($kode === $item->topik)>{{ $kat['label'] }}</option>@endforeach</select></td>
                    <td data-label="Status"><label class="sr-only" for="kata-aktif-{{ $item->id }}">Status {{ $item->kata }}</label><select id="kata-aktif-{{ $item->id }}" data-field="aktif" disabled><option value="1" @selected($item->aktif)>Aktif</option><option value="0" @selected(! $item->aktif)>Nonaktif</option></select></td>
                  </tr>
              @endforeach
              @endforeach
            </tbody>
          </table>
          <p class="config-keyword-empty" id="kata-kunci-kosong" hidden>Tidak ada kata kunci yang sesuai.</p>
        </div>
        <div class="adc-simpan">
          <span class="sub">Perubahan berlaku mulai pengambilan data berikutnya.</span>
          <button class="fd-btn fd-btn-primary" id="simpan-kata-kunci" disabled>Simpan kata kunci</button>
        </div>
        <noscript><p>Aktifkan JavaScript untuk mengubah daftar kata kunci.</p></noscript>
      </form>
      </details>
    </section>

    <section class="card panel config-secondary" id="jadwal-tema" aria-labelledby="judul-jadwal-tema">
      <div class="panel-head">
        <div>
          <h3 id="judul-jadwal-tema">Jadwal tema per jam</h3>
          <p class="sub">Tiap jam tetap 12 kata: inti (dicari tiap jam), tema jam itu (paling banyak 6), dan sisanya bergiliran dari kata yang paling lama tidak dicari. Semakin banyak kata kunci yang dicari, semakin banyak anggaran yang keluar, jadi jumlah per jam tidak bertambah. Tema yang beritanya mendadak naik tiga kali dari biasanya mengisi slot giliran jam berikutnya.</p>
          <p class="sub"><strong>@if (count($jadwalTema['jadwal'])) Dipakai: {{ count($jadwalTema['jadwal']) }} dari 24 jam terisi. @else Belum dipakai. Selama semua jam kosong, pengambilan memakai kata kunci aktif di atas. @endif</strong>@if ($jadwalTema['naik']) Naik kelas jam ini: <span class="adc-status is-info">{{ $jadwalTema['naik'] }}</span>@endif</p>
        </div>
      </div>
      <details class="config-lipat" @if ($errors->has('jadwal_tema')) open @endif>
      <summary class="fd-btn-outline">Atur jadwal tema</summary>
      <form method="post" action="/admin/konfigurasi/jadwal-tema" class="admin-config-form adc-form">
        @csrf
        {{-- Isian teks tetap jadi data yang dikirim; dengan JavaScript, isian ini disembunyikan dan diganti editor kata per kata. --}}
        <div class="adc-tema-bagian" data-tema-editor="inti" data-maks="3">
          <label class="adc-field" for="tema-inti">Kata inti
            <span class="adc-bantu">Dicari tiap jam. Paling banyak 3 kata.<span class="adc-tema-format"> Satu kata per baris.</span></span></label>
          <textarea id="tema-inti" name="inti" rows="3" maxlength="1000">{{ old('inti', $jadwalTema['inti']) }}</textarea>
        </div>
        <div class="adc-tema-bagian" data-tema-editor="tema" data-label-nama="Nama tema" data-label-kata="kata" data-tambah="Tambah tema">
          <label class="adc-field" for="tema-daftar">Tema
            <span class="adc-bantu">Kumpulan kata yang dicari bersama pada jam yang dipilih di bawah.<span class="adc-tema-format"> Satu tema per baris, contoh "Perlindungan anak: bully, perundungan, kekerasan anak".</span></span></label>
          <textarea id="tema-daftar" name="tema" rows="8" maxlength="20000">{{ old('tema', $jadwalTema['tema']) }}</textarea>
        </div>
        <div class="adc-tema-bagian" data-tema-editor="varian" data-label-nama="Istilah" data-label-kata="varian" data-tambah="Tambah istilah">
          <label class="adc-field" for="tema-varian">Varian istilah
            <span class="adc-bantu">Berita dicari dengan istilah dan semua variannya sekaligus.<span class="adc-tema-format"> Satu istilah per baris, contoh "oknum polisi: polisi nakal, propam".</span></span></label>
          <textarea id="tema-varian" name="varian" rows="4" maxlength="20000">{{ old('varian', $jadwalTema['varian']) }}</textarea>
        </div>
        <div class="adc-tema-bagian" data-tema-editor="wajib">
          <label class="adc-field" for="tema-wajib">Kata umum yang wajib bersama kata polisi
            <span class="adc-bantu">Data diambil hanya bila juga menyebut polisi, polri, polres, polsek, atau polda.<span class="adc-tema-format"> Pisahkan dengan koma, contoh "anak, sekolah, korban".</span></span></label>
          <textarea id="tema-wajib" name="wajib" rows="2" maxlength="5000">{{ old('wajib', $jadwalTema['wajib']) }}</textarea>
        </div>
        <label class="adc-field" for="tema-kategori">Kategori kata baru
          <span class="adc-bantu">Kata yang belum terdaftar masuk kategori ini. Kata di tema yang sudah berkategori ikut kategori temanya.</span>
          <select id="tema-kategori" name="kategori_baru"><option value="">Pilih kategori</option>@foreach ($pilihanKategori as $kode => $kat)<option value="{{ $kode }}" @selected(old('kategori_baru') === $kode)>{{ $kat['label'] }}</option>@endforeach</select></label>
        <fieldset class="adc-jadwal-tema">
          <legend>Tema tiap jam (WIB)</legend>
          @for ($jam = 0; $jam < 24; $jam++)
            <label class="adc-field" for="tema-jam-{{ $jam }}">{{ sprintf('%02d.00', $jam) }}
              @php $temaJam = old('jadwal.'.$jam, $jadwalTema['jadwal'][$jam] ?? ''); @endphp
              <select id="tema-jam-{{ $jam }}" name="jadwal[{{ $jam }}]" title="{{ $temaJam }}"><option value="">Tanpa tema</option>@if ($temaJam !== '' && ! in_array($temaJam, $jadwalTema['nama'], true))<option value="{{ $temaJam }}" selected>{{ $temaJam }}</option>@endif @foreach ($jadwalTema['nama'] as $namaTema)<option value="{{ $namaTema }}" @selected($namaTema === $temaJam)>{{ $namaTema }}</option>@endforeach</select></label>
          @endfor
        </fieldset>
        <div class="adc-tombol"><button class="fd-btn fd-btn-primary" id="simpan-jadwal-tema">Simpan jadwal tema</button></div>
      </form>
      </details>
      @if ($kataTema->isNotEmpty())
      <details class="config-lipat" id="hasil-kata-tema">
      <summary class="fd-btn-outline">Hasil kata tema ({{ $kataTema->flatten()->count() }} kata)</summary>
      <p class="sub">Hasil 7 hari tiap kata. Kata tema dicari bergiliran, jadi kata yang sepi belum tentu salah; lihat lagi setelah seminggu.</p>
      @foreach ($kataTema as $namaTema => $isiTema)
        @php $jamTema = collect($jadwalTema['jadwal'])->filter(fn ($t) => $t === $namaTema)->keys()->map(fn ($j) => sprintf('%02d.00', $j)); @endphp
        <h4 class="adc-tema-judul">{{ $namaTema }}@if ($jamTema->isNotEmpty()) <small class="fd-muted">· {{ $jamTema->implode(', ') }}</small>@endif</h4>
        <ul class="adc-tema-hasil">
          @foreach ($isiTema as $k)
            @php $h = $kesehatan[$k->id] ?? null; @endphp
            <li><strong>{{ $k->kata }}</strong>@if ($h) <span class="adc-status {{ ['bekerja' => 'is-ok', 'sepi' => 'is-off', 'berisik' => 'is-off', 'baru' => 'is-info'][$h['status']] ?? '' }}">{{ ucfirst($namaStatus[$h['status']] ?? $h['status']) }}</span>
              <small class="fd-muted">{{ $h['postingan'] }} postingan · {{ $h['alert'] }} sentimen</small>@endif</li>
          @endforeach
        </ul>
      @endforeach
      </details>
      @endif
    </section>

    <section class="card panel config-secondary" id="rekomendasi" aria-labelledby="judul-rekomendasi">
      <div class="panel-head">
        <div>
          <h3 id="judul-rekomendasi">Rekomendasi kata kunci</h3>
          <p class="sub">Frasa yang sedang ramai 7 hari terakhir tetapi belum jadi kata kunci.@if ($penuh && count($rekomendasi)) Daftar aktif penuh, jadi kata baru menggantikan satu kata lama.@endif</p>
        </div>
      </div>
      {{-- Dilipat supaya daftar kata kunci tetap jadi fokus halaman; terbuka sendiri setelah Ganti atau Abaikan (#rekomendasi). --}}
      @if (count($rekomendasi))<details class="config-lipat" id="lipat-rekomendasi">
      <summary class="fd-btn-outline">Lihat {{ count($rekomendasi) }} usulan</summary>@endif
      @forelse ($rekomendasi as $i => $r)
        <div class="adc-rek-baris">
          <div class="adc-rek-kata">
            <span class="adc-param-judul">{{ $r['kata'] }}@if ($r['naik']) <span class="adc-status is-info">Naik</span>@endif</span>
            <span class="adc-rek-angka"><b>{{ $r['jumlah'] }}</b> postingan minggu ini · minggu lalu {{ $r['sebelumnya'] }}</span>
            @if ($r['contoh'])<q class="adc-rek-contoh">{{ $r['contoh'] }}</q>@endif
          </div>
          <form method="post" action="/admin/konfigurasi/rekomendasi/tambah" class="adc-rek-isian{{ $penuh ? ' is-ganti' : '' }}">
            @csrf
            <input type="hidden" name="kata" value="{{ $r['kata'] }}">
            <label for="rek-topik-{{ $i }}">Kategori<span class="sr-only"> untuk {{ $r['kata'] }}</span>
            <select id="rek-topik-{{ $i }}" name="topik">
              @foreach ($kodeKategori as $kode)
                @php $jenis = \App\Support\Kategori::jenis($kode); @endphp
                <option value="{{ $kode }}" @selected($kode === ($r['topik'] ?? 'umum'))>{{ \App\Support\Kategori::label($kode) }}@if ($jenis) · {{ ucfirst($jenis) }}@endif</option>
              @endforeach
            </select></label>
            @if ($penuh)
              <label for="rek-ganti-{{ $i }}">Menggantikan<span class="sr-only"> kata kunci aktif, untuk {{ $r['kata'] }}</span>
              <select id="rek-ganti-{{ $i }}" name="ganti_id">
                @foreach ($urutGanti as $g)
                  <option value="{{ $g->id }}" @selected($loop->first)>{{ $g->kata }} ({{ $namaStatus[$kesehatan[$g->id]['status'] ?? ''] ?? 'aktif' }}, {{ $kesehatan[$g->id]['postingan'] ?? 0 }} postingan)</option>
                @endforeach
              </select></label>
            @endif
            <div class="adc-tombol">
              <button class="fd-btn fd-btn-primary" id="rek-tambah-{{ $i }}">{{ $penuh ? 'Ganti' : 'Tambahkan' }}</button>
              {{-- Abaikan punya formulir sendiri; atribut form membuat tombolnya bisa duduk di sebelah tombol utama. --}}
              <button class="adc-rek-abaikan" id="rek-abaikan-{{ $i }}" form="rek-form-abaikan-{{ $i }}">Abaikan</button>
            </div>
          </form>
          <form method="post" action="/admin/konfigurasi/rekomendasi/abaikan" id="rek-form-abaikan-{{ $i }}" hidden>
            @csrf
            <input type="hidden" name="kata" value="{{ $r['kata'] }}">
          </form>
        </div>
      @empty
        <p class="sub">Belum ada usulan. Usulan muncul bila satu kata ada di minimal {{ (int) config('ews.rekomendasi.minimal_postingan', 3) }} postingan baru.</p>
      @endforelse
      @if (count($rekomendasi))</details>
      <script>if (location.hash === '#rekomendasi') document.getElementById('lipat-rekomendasi').open = true;</script>@endif
    </section>

    <section class="card panel config-secondary" aria-labelledby="judul-kategori">
      <div class="panel-head">
        <div>
          <h3 id="judul-kategori">Kategori</h3>
          <p class="sub">Nama dan jenis (internal atau eksternal) tiap topik. Mengganti nama hanya mengubah tampilan. Kode baru muncul setelah dipakai di kata kunci.</p>
        </div>
      </div>
      <details class="config-lipat">
      <summary class="fd-btn-outline">Buka daftar kategori ({{ $kodeKategori->count() }})</summary>
      <form method="post" action="/admin/konfigurasi/kategori" class="admin-config-form adc-form">
        @csrf
        @foreach ($kodeKategori as $kode)
          @php $jenisSaatIni = (string) \App\Support\Kategori::jenis($kode); @endphp
          <div class="adc-field">
            <label class="sr-only" for="kat-label-{{ $kode }}">Nama kategori {{ $kode }}</label>
            <input id="kat-label-{{ $kode }}" name="kategori[{{ $kode }}][label]" maxlength="60" required value="{{ \App\Support\Kategori::label($kode) }}">
            <select id="kat-jenis-{{ $kode }}" name="kategori[{{ $kode }}][jenis]" aria-label="Jenis {{ $kode }}">
              <option value="" @selected($jenisSaatIni === '')>Belum ditentukan</option>
              <option value="internal" @selected($jenisSaatIni === 'internal')>Internal</option>
              <option value="eksternal" @selected($jenisSaatIni === 'eksternal')>Eksternal</option>
            </select>
          </div>
        @endforeach
        <div class="adc-tombol"><button class="fd-btn fd-btn-primary">Simpan kategori</button></div>
      </form>
      </details>
    </section>

  </div>
</div>
<script>
(() => {
  const list = document.getElementById('daftar-kata-kunci');
  const form = document.querySelector('.config-keyword-form');
  const payload = document.getElementById('cfg-kata');
  const search = document.getElementById('cari-kata-kunci');
  const tambah = document.getElementById('tambah-kata-kunci');
  const maks = {{ $maksAktif }};
  const count = document.getElementById('jumlah-kata-kunci');
  const empty = document.getElementById('kata-kunci-kosong');
  const save = document.getElementById('simpan-kata-kunci');
  const fields = ['kelompok', 'kata', 'aktif', 'topik'];
  const opsiKategori = @json(collect($pilihanKategori)->map(fn ($k, $kode) => '<option value="'.e($kode).'">'.e($k['label']).'</option>')->implode(''));
  const fieldOf = (row, field) => row.querySelector(`[data-field="${field}"]`);
  const lineOf = row => fields.map(field => {
    const value = fieldOf(row, field).value.trim();
    return field === 'topik' ? value.toLocaleLowerCase('id').replace(/\s+/g, '_') : value;
  }).join(';');
  // Baris judul kategori (tr.config-keyword-grup) bukan kata kunci: hanya tr[data-keyword-row] yang dihitung dan dikirim.
  const rows = () => [...list.querySelectorAll('tr[data-keyword-row]')];
  const initialLines = new Map(rows().map(row => [row, lineOf(row)]));
  let nextId = 0;
  let health = 'semua';

  document.getElementById('alat-kata-kunci').hidden = false;
  for (const field of list.querySelectorAll('[disabled]')) field.disabled = false;

  const changes = () => rows().filter(row => lineOf(row) !== initialLines.get(row));
  const updateSave = () => {
    save.disabled = changes().length === 0;
    // Kata baru hanya bisa ditambah setelah ada kata aktif yang dinonaktifkan.
    tambah.disabled = rows().filter(row => fieldOf(row, 'aktif').value === '1').length >= maks;
    tambah.title = tambah.disabled ? `Sudah ${maks} kata aktif. Nonaktifkan satu kata dulu.` : '';
  };

  const applyFilter = () => {
    const needle = search.value.trim().toLocaleLowerCase('id');
    let shown = 0;
    for (const row of rows()) {
      const matchesText = ['kata', 'topik', 'kelompok'].some(field => { const el = fieldOf(row, field); return `${el.value} ${el.selectedOptions?.[0]?.text ?? ''}`.toLocaleLowerCase('id').includes(needle); });
      const matchesHealth = health === 'semua' || row.dataset.status === health;
      row.hidden = initialLines.has(row) && !(matchesText && matchesHealth);
      if (!row.hidden) shown++;
    }
    for (const grup of list.querySelectorAll('tr.config-keyword-grup')) {
      grup.hidden = !rows().some(row => row.dataset.grup === grup.dataset.grup && !row.hidden);
    }
    count.textContent = `${shown} dari ${rows().length} kata`;
    empty.hidden = shown !== 0;
  };

  document.getElementById('tambah-kata-kunci').addEventListener('click', () => {
    const index = `baru-${nextId++}`;
    const row = document.createElement('tr');
    row.dataset.keywordRow = '';
    row.innerHTML = `<td data-label="Kelompok"><label class="sr-only" for="kata-kelompok-${index}">Kelompok kata baru</label><select id="kata-kelompok-${index}" data-field="kelompok"><option value="utama">Utama</option><option value="lanjutan">Lanjutan</option></select></td><td data-label="Kata"><label class="sr-only" for="kata-istilah-${index}">Kata kunci baru</label><input id="kata-istilah-${index}" data-field="kata" maxlength="120" required><button class="config-keyword-cancel" type="button">Batalkan</button></td><td data-label="Kategori"><label class="sr-only" for="kata-topik-${index}">Kategori kata baru</label><select id="kata-topik-${index}" data-field="topik" required><option value="" selected disabled>Pilih kategori</option>${opsiKategori}</select></td><td data-label="Status"><input type="hidden" data-field="aktif" value="1">Aktif</td>`;
    row.querySelector('button').addEventListener('click', () => {
      row.remove();
      document.getElementById('tambah-kata-kunci').focus();
      applyFilter();
      updateSave();
    });
    list.prepend(row);
    row.querySelector('[data-field="kata"]').focus();
    applyFilter();
    updateSave();
  });

  list.addEventListener('input', event => {
    const field = event.target;
    if (field.matches('input')) field.setCustomValidity(field.value.includes(';') ? 'Jangan pakai titik koma (;).' : '');
    updateSave();
  });
  for (const button of document.querySelectorAll('[data-saring-status]')) {
    button.addEventListener('click', () => {
      health = button.dataset.saringStatus;
      for (const lain of document.querySelectorAll('[data-saring-status]')) {
        const aktif = lain === button;
        lain.setAttribute('aria-pressed', String(aktif));
        lain.classList.toggle('is-aktif', aktif);
      }
      document.getElementById('lipat-kata-kunci').open = true;
      applyFilter();
    });
  }
  search.addEventListener('input', applyFilter);
  form.addEventListener('submit', event => {
    const edited = changes();
    if (edited.length === 0) { event.preventDefault(); return; }
    payload.value = edited.map(lineOf).join('\n');
  });
  applyFilter();
  updateSave();
})();

// Jadwal tema: editor kata per kata. Hasilnya ditulis balik ke textarea dengan format yang dibaca JadwalTema::baris().
(() => {
  const simpan = document.getElementById('simpan-jadwal-tema');
  if (!simpan) return;
  const selectJam = [...simpan.form.querySelectorAll('select[name^="jadwal["]')];
  const kata = s => s.replace(/\s+/g, ' ').trim().toLocaleLowerCase('id');
  const pecah = s => s.split(/[\n,]+/).map(kata).filter(Boolean);
  const el = (tag, cls = '', teks = '') => { const e = document.createElement(tag); e.className = cls; e.textContent = teks; return e; };
  let urut = 0;
  let blokTema = [];

  const kotakChip = (awal, maks = 0) => {
    const kotak = el('div', 'adc-chip-kotak');
    const daftar = el('ul', 'adc-chips');
    const isian = el('input', 'adc-chip-isian');
    isian.type = 'text';
    isian.id = `tema-chip-${urut++}`;
    isian.autocomplete = 'off';
    const isi = [];
    const segarkan = () => {
      daftar.replaceChildren(...isi.map((k, i) => {
        const li = el('li', 'adc-chip');
        const hapus = el('button', 'adc-chip-hapus', '×');
        hapus.type = 'button';
        hapus.setAttribute('aria-label', `Hapus ${k}`);
        hapus.addEventListener('click', () => { isi.splice(i, 1); segarkan(); isian.focus(); });
        li.append(el('span', '', k), hapus);
        return li;
      }));
      const penuh = maks > 0 && isi.length >= maks;
      isian.disabled = penuh;
      isian.placeholder = penuh ? `Sudah ${maks} kata` : (isi.length ? 'Tambah kata' : 'Tulis kata, tekan Enter');
    };
    const tambah = () => {
      for (const k of pecah(isian.value)) {
        if (k.length < 2 || k.length > 120) { isian.setCustomValidity(`"${k}" harus 2 sampai 120 huruf.`); isian.reportValidity(); return; }
        if (maks > 0 && isi.length >= maks) break;
        if (!isi.includes(k)) isi.push(k);
      }
      isian.value = '';
      isian.setCustomValidity('');
      segarkan();
    };
    isian.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); tambah(); }
      else if (e.key === 'Backspace' && isian.value === '' && isi.length) { isi.pop(); segarkan(); }
    });
    // Tempel "a, b, c" langsung jadi beberapa kata.
    isian.addEventListener('input', () => { isian.setCustomValidity(''); if (/[,\n]/.test(isian.value)) tambah(); });
    isian.addEventListener('blur', () => { if (isian.value.trim()) tambah(); });
    kotak.addEventListener('click', e => { if (e.target === kotak || e.target === daftar) isian.focus(); });
    isi.push(...[...new Set(awal)].slice(0, maks || undefined));
    segarkan();
    kotak.append(daftar, isian);
    return { kotak, isian, isi, tambah };
  };

  const segarkanJam = (ganti = new Map()) => {
    const nama = [...new Set(blokTema.map(b => b.nama.value.trim()).filter(Boolean))];
    for (const s of selectJam) {
      const v = ganti.get(s.value) ?? s.value;
      s.replaceChildren(new Option('Tanpa tema', ''), ...nama.map(n => new Option(n, n)));
      s.value = nama.includes(v) ? v : '';
      s.title = s.value;
    }
  };

  const editor = [...document.querySelectorAll('[data-tema-editor]')].map(bagian => {
    const jenis = bagian.dataset.temaEditor;
    const ta = bagian.querySelector('textarea');
    const label = bagian.querySelector('label');
    ta.hidden = true;
    bagian.querySelector('.adc-tema-format').hidden = true;

    if (jenis === 'inti' || jenis === 'wajib') {
      const c = kotakChip(pecah(ta.value), Number(bagian.dataset.maks) || 0);
      label.htmlFor = c.isian.id;
      bagian.append(c.kotak);
      return { chip: [c], periksa: () => {}, tulis: () => { ta.value = c.isi.join(jenis === 'inti' ? '\n' : ', '); } };
    }

    const { labelNama, labelKata, tambah: teksTambah } = bagian.dataset;
    const wadah = el('div', 'adc-tema-daftar');
    const blok = [];
    const tombolTambah = el('button', 'fd-btn-outline adc-tema-tambah', `+ ${teksTambah}`);
    tombolTambah.type = 'button';
    const tambahBlok = (namaAwal = '', kataAwal = []) => {
      const b = el('div', 'adc-tema-blok');
      const nama = el('input', 'adc-tema-nama');
      nama.type = 'text';
      nama.maxLength = 80;
      nama.value = namaAwal;
      nama.placeholder = labelNama;
      const c = kotakChip(kataAwal);
      const hapus = el('button', 'fd-btn-outline adc-tema-hapus', 'Hapus');
      hapus.type = 'button';
      const item = { b, nama, c, lama: namaAwal };
      const beriLabel = () => {
        const n = nama.value.trim() || 'baru';
        nama.setAttribute('aria-label', `${labelNama} ${blok.indexOf(item) + 1}`);
        c.isian.setAttribute('aria-label', `Tambah ${labelKata} untuk ${n}`);
        hapus.setAttribute('aria-label', `Hapus ${labelNama.toLocaleLowerCase('id')} ${n}`);
      };
      nama.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); c.isian.focus(); } });
      nama.addEventListener('input', () => { nama.setCustomValidity(''); beriLabel(); });
      nama.addEventListener('change', () => {
        if (jenis !== 'tema') return;
        const baru = nama.value.trim();
        segarkanJam(item.lama && baru ? new Map([[item.lama, baru]]) : new Map());
        item.lama = baru;
      });
      hapus.addEventListener('click', () => {
        blok.splice(blok.indexOf(item), 1);
        b.remove();
        blok.forEach(x => x.beriLabel());
        if (jenis === 'tema') segarkanJam();
        tombolTambah.focus();
      });
      item.beriLabel = beriLabel;
      blok.push(item);
      beriLabel();
      b.append(nama, c.kotak, hapus);
      wadah.append(b);
      return item;
    };
    for (const baris of ta.value.split(/\r?\n/)) {
      if (!baris.trim()) continue;
      const [n, ...sisa] = baris.split(':');
      tambahBlok(n.replace(/\s+/g, ' ').trim(), pecah(sisa.join(':')));
    }
    if (!blok.length) tambahBlok();
    tombolTambah.addEventListener('click', () => tambahBlok().nama.focus());
    label.htmlFor = blok[0].nama.id = `tema-nama-${urut++}`;
    bagian.append(wadah, tombolTambah);
    if (jenis === 'tema') blokTema = blok;

    return {
      get chip() { return blok.map(x => x.c); },
      periksa: () => {
        for (const { nama, c } of blok) {
          const n = nama.value.trim();
          const kosong = !n && !c.isi.length;
          nama.setCustomValidity(kosong ? '' : !n ? `Isi ${labelNama.toLocaleLowerCase('id')}.` : n.includes(':') ? 'Jangan pakai titik dua (:).' : '');
          // Teks yang masih tertinggal berarti kata tidak sah; pesan dari tambah() dibiarkan.
          if (!c.isian.value.trim()) c.isian.setCustomValidity(n && !c.isi.length ? `Tambahkan paling sedikit satu ${labelKata}.` : '');
        }
      },
      tulis: () => { ta.value = blok.filter(x => x.nama.value.trim() && x.c.isi.length).map(x => `${x.nama.value.trim()}: ${x.c.isi.join(', ')}`).join('\n'); },
    };
  });

  // Klik (juga Enter yang mengirim form) terjadi sebelum validasi bawaan peramban: kata yang masih diketik ikut disimpan.
  simpan.addEventListener('click', () => {
    for (const e of editor) for (const c of e.chip) if (c.isian.value.trim()) c.tambah();
    for (const e of editor) { e.periksa(); e.tulis(); }
  });
})();
</script>
@endsection
