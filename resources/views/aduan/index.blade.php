@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Data Sentimen')

@push('kepala')
<link rel="stylesheet" href="/assets/css/u-umum.css?v={{ filemtime(public_path('assets/css/u-umum.css')) }}">
<link rel="stylesheet" href="/assets/css/u-admin-rapi.css?v={{ filemtime(public_path('assets/css/u-admin-rapi.css')) }}">
@endpush
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/antrean.css?v={{ filemtime(public_path('assets/css/antrean.css')) }}">
@endpush

@section('isi')
@php
  $kosong = ['belum_lengkap' => 'Tidak ada aduan yang menunggu dilengkapi.', 'lengkap' => 'Aduan yang isi dan lokasinya sudah lengkap muncul di sini, siap dijadikan tiket.', 'menjadi_tiket' => 'Aduan yang sudah dijadikan tiket muncul di sini, dengan nomor tiket ini.', 'ditolak' => 'Aduan yang ditolak muncul di sini, lengkap dengan alasannya.'];
  $kurang = $terpilih ? $terpilih->kurang() : [];
  $tautan = fn (array $ubah) => '/aduan?'.http_build_query(array_filter(array_merge(['status' => $tab], $saring, $ubah), fn ($nilai) => $nilai !== null && $nilai !== ''));
  $chip = [];
  if ($saring['q']) { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$saring['q'].'”', 'hapus' => $tautan(['q' => null])]; }
  if ($saring['kanal']) { $chip[] = ['label' => 'Kanal', 'nilai' => implode(', ', array_map(fn ($k) => $kanal[$k], explode(',', $saring['kanal']))), 'hapus' => $tautan(['kanal' => null])]; }
  if ($saring['urut']) { $chip[] = ['label' => 'Urutan', 'nilai' => 'Terlama', 'hapus' => $tautan(['urut' => null])]; }
  $aksiKartu = ['belum_lengkap' => 'Lengkapi', 'lengkap' => 'Proses', 'menjadi_tiket' => 'Lihat', 'ditolak' => 'Lihat'];
  // Form Catat dan Lengkapi memakai nama kolom yang sama: old() dan galat hanya dipakai form yang dikirim (penanda _form).
  $kunciCatat = ['kanal', 'isi', 'nama_pelapor', 'kontak', 'lokasi_teks', 'satuan_wilayah_id'];
  $formLama = old('_form');
  $lamaCatat = $formLama === 'catat' || ($formLama === null && $errors->hasAny($kunciCatat));
  $lamaLengkapi = $terpilih && $formLama === 'lengkapi-'.$terpilih->id;
  $lama = fn (bool $dariForm, string $kunci, $bawaan = null) => $dariForm ? old($kunci, $bawaan) : $bawaan;
@endphp

@include('partials.bilah-alat', [
  'aksi' => '/aduan', 'q' => $saring['q'], 'placeholder' => 'Cari kode, isi, lokasi, atau pelapor…', 'jumlahFilter' => $saring['kanal'] ? 1 : 0,
  'urut' => $saring['urut'] ?? '', 'opsiUrut' => ['' => 'Terbaru', 'terlama' => 'Terlama'], 'tersembunyi' => ['status' => $tab],
  'filterView' => 'aduan._filter', 'pilView' => 'aduan._pil', 'aturUlang' => $tautan(['kanal' => null]),
])

@include('partials.baris-hasil', ['jumlah' => $daftar->total(), 'satuan' => 'aduan', 'keterangan' => mb_strtolower($tabs[$tab]), 'chip' => $chip, 'hapusSemua' => '/aduan?status='.$tab])

<div class="ant-grid">
  <section class="ant-daftar" aria-label="Daftar aduan">
    <div class="ant-kartu-list">
    @forelse ($daftar as $item)
      @php $dipilih = $terpilih && $terpilih->id === $item->id; @endphp
      <article class="fd-card fd-topik ant-kartu{{ $dipilih ? ' is-dipilih' : '' }}" aria-labelledby="adu-{{ $item->id }}" @if ($dipilih) aria-current="true" @endif>
        <div class="fd-topik-isi">
          <p class="fd-crumb"><span>{{ $kanal[$item->kanal] ?? $item->kanal }}</span><span aria-hidden="true">›</span><span>{{ $item->wilayah?->nama ?? ($item->lokasi_teks ?: 'Lokasi belum diisi') }}</span><span aria-hidden="true">›</span><span class="fd-crumb-akhir fd-n">{{ $item->kode }}</span></p>
          <h2 id="adu-{{ $item->id }}" class="ant-adu-isi">{{ \Illuminate\Support\Str::limit($item->isi, 160) }}</h2>
          <div class="fd-aksi">
            <span class="fd-aksi-teks"><time>{{ $item->created_at->timezone(\App\Support\Zona::nama())->translatedFormat('d M, H.i') }} {{ \App\Support\Zona::label() }}</time>@if ($item->status === 'belum_lengkap' && $item->kurang()) · kurang: {{ implode(' dan ', $item->kurang()) }}@endif</span>
            <span class="fd-aksi-tombol"><a class="fd-btn fd-tautan-kartu {{ $dipilih ? 'fd-btn-outline' : 'fd-btn-primary' }}" href="{{ $tautan(['id' => $item->id, 'page' => request()->query('page')]) }}#adu-detail" aria-describedby="adu-{{ $item->id }}" @if ($dipilih) aria-current="true" @endif>{{ $dipilih ? 'Sedang dibuka' : $aksiKartu[$item->status] ?? 'Lihat' }}</a></span>
          </div>
        </div>
      </article>
    @empty
      <div class="fd-card fd-kosong" role="status">
        <p>{{ $chip ? 'Tidak ada aduan yang cocok dengan pencarian atau filter ini.' : $kosong[$tab] }}</p>
        @if ($chip)<a class="fd-btn fd-btn-primary" href="/aduan?status={{ $tab }}">Hapus filter</a>@endif
        @if ($tabLain)<a class="fd-link" href="{{ $tautan(['status' => $tabLain]) }}">Ada {{ $jumlah[$tabLain] }} di {{ $tabs[$tabLain] }}</a>@endif
      </div>
    @endforelse
    </div>
    {{ $daftar->links() }}
  </section>

  <section class="fd-card ant-detail" id="adu-detail" aria-label="Detail aduan">
    @if ($terpilih)
      <div class="adu-detail-kepala"><h3>{{ $terpilih->kode }}</h3><span class="adu-chip">{{ $tabs[$terpilih->status] ?? $terpilih->status }}</span></div>
      @error('aksi')<p class="callout bad" role="alert">{{ $message }}</p>@enderror
      <h4 class="adu-judul-seksi">Data aduan</h4>
      <dl class="adu-info">
        <div><dt>Kanal</dt><dd>{{ $kanal[$terpilih->kanal] ?? $terpilih->kanal }}</dd></div>
        <div><dt>Pelapor</dt><dd>{{ $terpilih->nama_pelapor ?: 'Tidak disebutkan' }}</dd></div>
        <div><dt>Kontak (terenkripsi)</dt><dd>{{ $terpilih->kontak ?: '—' }}</dd></div>
        <div><dt>Lokasi</dt><dd>{{ $terpilih->lokasi_teks ?: ($terpilih->wilayah?->nama ?? '—') }}</dd></div>
      </dl>
      <p class="adu-isi">{{ $terpilih->isi }}</p>

      @if ($terpilih->status === 'menjadi_tiket')
        <p class="sub">Sudah menjadi tiket @if ($bolehBukaTiket)<a href="/tiket/{{ $terpilih->tiket_id }}">{{ $terpilih->tiket?->nomor }}</a>@else<b class="fd-n">{{ $terpilih->tiket?->nomor }}</b>@endif.</p>
      @elseif ($terpilih->status === 'ditolak')
        <p class="sub">Ditolak. Alasan: {{ $terpilih->alasan_tolak }}</p>
      @else
        @if ($kurang)<p class="callout warn">Belum lengkap: {{ implode(' dan ', array_map(fn ($k) => $k === 'isi' ? 'isi aduan (minimal 30 karakter)' : 'lokasi', $kurang)) }}.</p>@endif
        <form method="post" action="/aduan/{{ $terpilih->id }}/lengkapi" class="adu-seksi">@csrf
          <input type="hidden" name="_form" value="lengkapi-{{ $terpilih->id }}">
          <h4>Lengkapi</h4>
          <label for="adu-lokasi">Lokasi kejadian</label>
          <input id="adu-lokasi" name="lokasi_teks" type="text" maxlength="255" value="{{ $lama($lamaLengkapi, 'lokasi_teks', $terpilih->lokasi_teks) }}">
          @if ($lamaLengkapi)@error('lokasi_teks')<p class="lv-galat" role="alert">{{ $message }}</p>@enderror @endif
          <label for="adu-wilayah">Wilayah satuan</label>
          <select id="adu-wilayah" name="satuan_wilayah_id" data-cari="Cari satuan"><option value="">Belum dipilih</option>@foreach ($wilayah as $w)<option value="{{ $w->id }}" @selected((int) $lama($lamaLengkapi, 'satuan_wilayah_id', $terpilih->satuan_wilayah_id) === $w->id)>{{ $w->nama }}</option>@endforeach</select>
          @if ($lamaLengkapi)@error('satuan_wilayah_id')<p class="lv-galat" role="alert">{{ $message }}</p>@enderror @endif
          <label for="adu-isi">Isi aduan</label>
          <textarea id="adu-isi" name="isi" rows="4" minlength="10" maxlength="5000" required>{{ $lama($lamaLengkapi, 'isi', $terpilih->isi) }}</textarea>
          @if ($lamaLengkapi)@error('isi')<p class="lv-galat" role="alert">{{ $message }}</p>@enderror @endif
          <div class="adu-aksi"><button class="btn btn-primary btn-sm" type="submit">Simpan kelengkapan</button></div>
        </form>

        @if ($terpilih->status === 'lengkap' && $bolehTiket)
          <form method="post" action="/aduan/{{ $terpilih->id }}/tiket" class="adu-seksi">@csrf
            <h4>Disposisikan ke Polres</h4>
            <label for="adu-polres">Polres tujuan</label>
            @php $galatPolres = $errors->first('polres_id') ?: $errors->first('polda_id'); @endphp
            <select id="adu-polres" name="polres_id" data-cari="Cari Polres" required @if ($galatPolres) aria-invalid="true" aria-describedby="adu-polres-galat" @endif><option value="">Pilih Polres</option>@foreach ($polres as $p)<option value="{{ $p->id }}" @selected((int) old('polres_id', $terpilih->satuan_wilayah_id) === $p->id)>{{ $p->nama }}</option>@endforeach</select>
            @if ($galatPolres)<p class="lv-galat" id="adu-polres-galat" role="alert">{{ $galatPolres }}</p>@endif
            <label for="adu-urgensi">Tingkat urgensi</label>
            <select id="adu-urgensi" name="tingkat_urgensi">@foreach (['sedang' => 'Sedang', 'tinggi' => 'Tinggi', 'kritis' => 'Kritis', 'rendah' => 'Rendah'] as $kode => $nama)<option value="{{ $kode }}" @selected(old('tingkat_urgensi') === $kode)>{{ $nama }}</option>@endforeach</select>
            @error('tingkat_urgensi')<p class="lv-galat" role="alert">{{ $message }}</p>@enderror
            <div class="adu-aksi"><button class="btn btn-primary btn-sm" type="submit">Kirim tiket penanganan</button></div>
          </form>
        @endif

        <form method="post" action="/aduan/{{ $terpilih->id }}/tolak" class="adu-seksi" onsubmit="return confirm('Tolak aduan ini?')">@csrf
          <h4>Tolak aduan</h4>
          <label for="adu-alasan">Alasan (wajib)</label>
          <input id="adu-alasan" name="alasan" type="text" maxlength="1000" required>
          @error('alasan')<p class="lv-galat" role="alert">{{ $message }}</p>@enderror
          <div class="adu-aksi"><button class="btn btn-ghost btn-sm btn-bahaya" type="submit">Tolak</button></div>
        </form>
      @endif
    @else
      @include('aduan._panduan')
    @endif
  </section>
</div>

<dialog id="adu-catat" class="adu-dialog" aria-labelledby="adu-catat-judul">
  <form method="post" action="/aduan" class="adu-seksi">@csrf
    <input type="hidden" name="_form" value="catat">
    <h3 id="adu-catat-judul">Catat aduan</h3>
    <p class="sub">Untuk aduan yang diterima lewat telepon, surat, atau WhatsApp.</p>
    @if ($lamaCatat)@foreach ($kunciCatat as $kunci)@error($kunci)<p class="callout warn" role="alert">{{ $message }}</p>@enderror @endforeach @endif
    <label for="adu-kanal">Kanal</label>
    <select id="adu-kanal" name="kanal" required>@foreach (['telepon' => 'Telepon', 'surat' => 'Surat', 'whatsapp' => 'WhatsApp', 'lainnya' => 'Lainnya'] as $kode => $nama)<option value="{{ $kode }}" @selected($lama($lamaCatat, 'kanal') === $kode)>{{ $nama }}</option>@endforeach</select>
    <label for="adu-baru-isi">Isi aduan</label>
    <textarea id="adu-baru-isi" name="isi" rows="4" minlength="10" maxlength="5000" required>{{ $lama($lamaCatat, 'isi') }}</textarea>
    <label for="adu-baru-nama">Nama pelapor (boleh kosong)</label>
    <input id="adu-baru-nama" name="nama_pelapor" type="text" maxlength="255" value="{{ $lama($lamaCatat, 'nama_pelapor') }}">
    <label for="adu-baru-kontak">Kontak pelapor (boleh kosong)</label>
    <input id="adu-baru-kontak" name="kontak" type="text" maxlength="255" value="{{ $lama($lamaCatat, 'kontak') }}">
    <label for="adu-baru-lokasi">Lokasi kejadian</label>
    <input id="adu-baru-lokasi" name="lokasi_teks" type="text" maxlength="255" value="{{ $lama($lamaCatat, 'lokasi_teks') }}">
    <label for="adu-baru-wilayah">Wilayah satuan</label>
    <select id="adu-baru-wilayah" name="satuan_wilayah_id" data-cari="Cari satuan"><option value="">Belum dipilih</option>@foreach ($wilayah as $w)<option value="{{ $w->id }}" @selected((int) $lama($lamaCatat, 'satuan_wilayah_id') === $w->id)>{{ $w->nama }}</option>@endforeach</select>
    <div class="um-u-aksi-dialog"><button type="button" class="btn btn-ghost btn-sm" data-tutup-catat>Batal</button><button type="submit" class="btn btn-primary btn-sm">Simpan aduan</button></div>
  </form>
</dialog>
<script>
(() => {
  const dialog = document.getElementById('adu-catat');
  document.querySelectorAll('[data-catat-aduan]').forEach((b) => b.addEventListener('click', () => dialog.showModal()));
  dialog.querySelector('[data-tutup-catat]').addEventListener('click', () => dialog.close());
  @if ($lamaCatat && $errors->hasAny($kunciCatat)) dialog.showModal(); @endif
})();
</script>
<script>
  // Layar lebar: daftar bergulir sendiri; kartu yang sedang dibuka digulir ke tengah daftar setelah halaman dimuat ulang.
  (() => {
    const l = document.querySelector('.ant-grid:not(.is-tunggal) > .ant-daftar'), k = l?.querySelector('.ant-kartu.is-dipilih');
    if (k && getComputedStyle(l).overflowY === 'auto') l.scrollTop += k.getBoundingClientRect().top - l.getBoundingClientRect().top - (l.clientHeight - k.offsetHeight) / 2;
  })();
</script>
@endsection
