@extends('layouts.app')

@section('judul', $tiket->ringkasan)
@section('petunjuk', 'Tahap klarifikasi hoaks untuk tiket ini, dari verifikasi fakta sampai publikasi.')
@section('gaya-c', '1')
@section('kembali', '/hoaks')

@push('kepala')
<link rel="stylesheet" href="/assets/css/p-polres.css?v={{ filemtime(public_path('assets/css/p-polres.css')) }}">
<link rel="stylesheet" href="/assets/css/p-core-content.css?v={{ filemtime(public_path('assets/css/p-core-content.css')) }}">
<link rel="stylesheet" href="/assets/css/p-hoaks.css?v={{ filemtime(public_path('assets/css/p-hoaks.css')) }}">
<link rel="stylesheet" href="/assets/css/u-umum.css?v={{ filemtime(public_path('assets/css/u-umum.css')) }}">
@endpush
@push('skrip')
<script src="/assets/js/flyer-hoaks.js?v={{ filemtime(public_path('assets/js/flyer-hoaks.js')) }}" defer></script>
@endpush
@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/rincian-c.css?v={{ filemtime(public_path('assets/css/rincian-c.css')) }}">
@endpush

@section('isi')
@php
  $tingkatLabel = [
    'kritis' => ['badge-critical', 'Kritis'],
    'tinggi' => ['badge-high', 'Tinggi'],
    'sedang' => ['badge-medium', 'Sedang'],
    'rendah' => ['badge-low', 'Rendah'],
  ];
  $cek = $tiket->hasilCek->last();
@endphp
<div class="pg-hoaks">
  <div class="hk-head">
    <div>
      <div class="hk-chips" aria-label="Status tiket">
        <span class="badge badge-critical"><i class="badge-dot" aria-hidden="true"></i>Hoaks</span>
        @if ($tingkatLabel[$tiket->tingkat_urgensi] ?? null)
          <span class="badge {{ $tingkatLabel[$tiket->tingkat_urgensi][0] }}"><i class="badge-dot" aria-hidden="true"></i>{{ $tingkatLabel[$tiket->tingkat_urgensi][1] }}</span>
        @endif
      </div>
      <p class="hk-meta">
        {{ $tiket->nomor }} ·
        {{ $tiket->wilayah_teks ?: 'Wilayah belum tercatat' }}
        @if ($mention !== null) · {{ number_format($mention, 0, ',', '.') }} postingan terkait data @endif
        · dibuka {{ $tiket->created_at->timezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('d M Y, H.i') }} {{ \App\Support\Zona::label() }}
      </p>
    </div>
    <div class="hk-head-actions">
      {{-- Status klarifikasi: pil sendiri di kanan, warnanya tidak dipakai level urgensi. --}}
      <span class="badge hk-status {{ $klarifikasi->exists ? 'is-dikirim' : 'is-belum' }}"><span class="fd-sr">Klarifikasi: </span><i class="badge-dot" aria-hidden="true"></i>{{ $klarifikasi->exists ? 'Tersimpan' : 'Belum dibuat' }}</span>
      <span class="hk-satuan">Satuan: <b>{{ $tiket->satuanTujuan->nama }}</b></span>
    </div>
  </div>

  <section class="card panel card-accent" aria-labelledby="hk-tahap">
    <div class="panel-head">
      <div>
        <h3 id="hk-tahap">Tahap klarifikasi</h3>
        <div class="sub">Enam tahap, dihitung dari data yang sudah tersimpan</div>
      </div>
    </div>
    <ol class="hk-steps" aria-label="Tahap klarifikasi">
      @foreach ($tahap as $langkah)
        <li class="hk-step is-{{ $langkah['state'] }}" @if ($langkah['state'] === 'now') aria-current="step" @endif>
          <span class="bar" aria-hidden="true"></span>
          <span class="lb">{{ $loop->iteration }}. {{ $langkah['label'] }}</span>
          <span class="nt">
            @if ($langkah['state'] === 'done' && $langkah['waktu']) {{ $langkah['waktu']->copy()->timezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('H.i') }}
            @elseif ($langkah['state'] === 'now') sekarang
            @elseif ($langkah['state'] === 'opsional') opsional
            @else —
            @endif
          </span>
        </li>
      @endforeach
    </ol>
  </section>

  <div class="hk-row-a">
    <section class="card panel card-accent hk-verifikasi" aria-labelledby="hk-verifikasi">
      <div class="panel-head">
        <div>
          <h3 id="hk-verifikasi">Verifikasi fakta</h3>
          <div class="sub">Hanya dari data yang tercatat di tiket ini</div>
        </div>
      </div>
      <ul class="hk-checks">
        <li class="hk-check">
          <span class="st {{ $cek ? 'st-done' : '' }}"><i aria-hidden="true"></i>{{ $cek ? 'Selesai' : 'Belum' }}</span>
          <div><div class="t">Hasil cek hoaks</div><div class="n">{{ $cek ? 'Hoaks'.($cek->waktu ? ' · dicatat '.$cek->waktu->timezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('d M H.i') : '') : 'Belum ada hasil cek' }}</div></div>
        </li>
        <li class="hk-check">
          <span class="st {{ $mention ? 'st-done' : '' }}"><i aria-hidden="true"></i>{{ $mention ? 'Selesai' : 'Belum' }}</span>
          <div><div class="t">Postingan terkait data</div><div class="n">{{ $mention !== null ? number_format($mention, 0, ',', '.').' postingan tercatat' : 'Data tiket belum terhubung' }}</div></div>
        </li>
        <li class="hk-check">
          <span class="st {{ $klarifikasi->exists ? 'st-done' : '' }}"><i aria-hidden="true"></i>{{ $klarifikasi->exists ? 'Selesai' : 'Belum' }}</span>
          <div><div class="t">Fakta klarifikasi tersimpan</div><div class="n">{{ $klarifikasi->exists ? 'Teks tersimpan' : 'Belum ada teks' }}</div></div>
        </li>
      </ul>
    </section>

    @include('hoaks._flyer-kartu', ['kelas' => 'card panel card-accent'])
  </div>
  @include('hoaks._flyer-dialog')

  @if ($klarifikasi->exists)
  <div class="hk-row-b">
    <section class="card panel flush card-accent" aria-labelledby="hk-publikasi">
      <div class="panel-head">
        <div>
          <h3 id="hk-publikasi">Publikasi per kanal</h3>
          <div class="sub">Tambah kanal, catat tautan unggahan dan jangkauannya, atau hapus kanal yang tidak dipakai. Mengisi kanal yang sudah ada akan memperbarui barisnya.</div>
        </div>
        @if ($jangkauan > 0)
          <span class="hk-total">Total jangkauan <b>{{ number_format($jangkauan, 0, ',', '.') }}</b></span>
        @endif
      </div>
      <div class="table-wrap hk-pub">
        <table class="tix">
          <thead>
            <tr><th scope="col">Kanal</th><th scope="col">Tautan</th><th scope="col">Tayang</th><th scope="col" class="r">Jangkauan</th><th scope="col">Status</th><th scope="col">Aksi</th></tr>
          </thead>
          <tbody>
          @forelse ($kanalDaftar as $p)
            <tr>
              <td class="ch">{{ $p->kanal }}</td>
              <td class="tautan">{{ $p?->tautan ?? '—' }}</td>
              <td class="tm">{{ $p?->tayang_pada?->timezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('d M H.i') ?? 'Belum' }}</td>
              <td class="rc">{{ $p?->jangkauan !== null ? number_format($p->jangkauan, 0, ',', '.') : '—' }}</td>
              <td>
                @if ($p?->tayang_pada)
                  <span class="st st-done"><i aria-hidden="true"></i>Tayang</span>
                @else
                  <span class="st"><i aria-hidden="true"></i>Belum diunggah</span>
                @endif
              </td>
              <td>
                <form method="post" action="/hoaks/{{ $tiket->id }}/publikasi/{{ $p->id }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Hapus kanal '.$p->kanal.' dari daftar?') }})">
                  @csrf @method('DELETE')
                  <button type="submit" class="btn btn-ghost btn-sm" aria-label="Hapus kanal {{ $p->kanal }}">Hapus</button>
                </form>
              </td>
            </tr>
          @empty
            <tr><td colspan="6">Belum ada kanal. Tambahkan kanal tempat klarifikasi diunggah.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
      <form method="post" action="/hoaks/{{ $tiket->id }}/publikasi" class="hk-pub-form">
        @csrf
        <label class="hk-field">Kanal
          <input class="fld" name="kanal" list="hk-kanal-saran" maxlength="30" required placeholder="Instagram, TikTok, WhatsApp…">
          <datalist id="hk-kanal-saran">
            @foreach (collect(\App\Models\KlarifikasiPublikasi::KANAL)->merge($kanalDaftar->pluck('kanal'))->unique() as $kanal)<option value="{{ $kanal }}"></option>@endforeach
          </datalist>
        </label>
        <label class="hk-field">Tautan unggahan
          <input class="fld" name="tautan" type="url" placeholder="https://">
        </label>
        <label class="hk-field">Jangkauan
          <input class="fld" name="jangkauan" type="number" min="0" placeholder="Boleh kosong">
        </label>
        <button type="submit" class="btn btn-dark btn-sm">Simpan kanal</button>
      </form>
      @if ($publikasi->has(\App\Models\KlarifikasiPublikasi::KANAL_RESMI) && $tiket->status === \App\Enums\StatusTiket::Tertangani)
        <a class="btn btn-ghost btn-sm" href="{{ route('hoaks.resmi', $tiket->id) }}">Buka klarifikasi resmi</a>
      @elseif ($bolehTerbit && $tiket->status === \App\Enums\StatusTiket::Tertangani)
        <form method="post" action="/hoaks/{{ $tiket->id }}/terbitkan" class="hk-pub-form">
          @csrf
          <p class="sub">Judul dan fakta akan terlihat oleh siapa pun yang membuka tautan.</p>
          <button type="submit" class="btn btn-primary btn-sm">Terbitkan klarifikasi resmi</button>
        </form>
      @endif
    </section>

  </div>
  @endif
</div>
@endsection
