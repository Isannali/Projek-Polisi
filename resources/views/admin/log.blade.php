@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Log aktivitas')
@section('petunjuk', 'Siapa menambah, mengubah, atau menghapus data, kapan, dan dari alamat IP mana. Terbaru di atas.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
@php
  // Nama tabel ke kata di layar; "isu" ditulis "data" (istilah tampilan).
  $namaEntitas = fn (?string $e) => [
    'isu' => 'data', 'sumber_konten' => 'postingan', 'pengguna' => 'akun', 'pengguna_peran' => 'peran akun',
    'pengguna_hak' => 'hak akun', 'topik_besar' => 'topik',
  ][$e] ?? str_replace('_', ' ', (string) $e);
  $namaAksi = fn (string $a) => match ($a) {
    'data.buat' => 'Tambah', 'data.ubah' => 'Ubah', 'data.hapus' => 'Hapus',
    default => ucfirst(str_replace(['isu.', '.', '_'], ['data.', ' · ', ' '], $a)),
  };
  $kelasAksi = fn (string $a) => match (true) {
    str_contains($a, 'hapus') => 'is-off', str_contains($a, 'buat') || str_contains($a, 'tambah') => 'is-ok', default => '',
  };
  $nilai = fn ($v) => match (true) { $v === null => '—', is_bool($v) => $v ? 'ya' : 'tidak', is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), default => (string) $v };
  $param = array_filter(['cari' => $cari, 'entitas' => $filterEntitas, 'tanggal' => $filterTanggal]);
  $tautan = fn (array $ubah) => '/admin/log'.(($q = http_build_query(array_filter(array_merge($param, $ubah)))) ? '?'.$q : '');
  $chip = [];
  if ($cari !== '') { $chip[] = ['label' => 'Cari', 'nilai' => '“'.$cari.'”', 'hapus' => $tautan(['cari' => null])]; }
  if ($filterEntitas !== '') { $chip[] = ['label' => 'Jenis data', 'nilai' => $namaEntitas($filterEntitas), 'hapus' => $tautan(['entitas' => null])]; }
  if ($filterTanggal !== '') { $chip[] = ['label' => 'Tanggal', 'nilai' => $filterTanggal, 'hapus' => $tautan(['tanggal' => null])]; }
  $jumlahFilter = ($filterEntitas !== '' ? 1 : 0) + ($filterTanggal !== '' ? 1 : 0);
@endphp
<div class="pg-admin-accounts adc-rapat">
<section class="fd-toolbar fd-card" aria-label="Cari dan saring log">
  <form method="get" action="/admin/log" role="search" class="fd-search-row">
    <span class="fd-search">
      <svg class="icon" aria-hidden="true" width="18" height="18"><use href="#ic-search"/></svg>
      <label for="log-cari" class="fd-sr">Cari log</label>
      <input id="log-cari" type="search" name="cari" value="{{ $cari }}" maxlength="120" placeholder="Cari nama, username, atau tindakan…">
    </span>
    <details class="fd-filter">
      <summary class="fd-btn-outline">Filter @if ($jumlahFilter)<span class="fd-badge">{{ $jumlahFilter }}</span>@endif</summary>
      <div class="fd-filter-panel">
        <label for="filter-entitas">Jenis data
          <select id="filter-entitas" name="entitas"><option value="">Semua jenis</option>@foreach ($daftarEntitas as $e)<option value="{{ $e }}" @selected($filterEntitas === $e)>{{ ucfirst($namaEntitas($e)) }}</option>@endforeach</select>
        </label>
        <label for="filter-tanggal">Tanggal ({{ \App\Support\Zona::label() }})
          <input id="filter-tanggal" type="date" name="tanggal" value="{{ $filterTanggal }}">
        </label>
        <button type="submit" class="fd-btn fd-btn-primary">Terapkan</button>
        @if ($jumlahFilter)<a class="fd-btn-outline" href="{{ $tautan(['entitas' => null, 'tanggal' => null]) }}">Atur ulang filter</a>@endif
      </div>
    </details>
    <button type="submit" class="fd-btn fd-btn-primary fd-cari-btn">Cari</button>
  </form>
</section>

<div class="adc-hasil-baris">
  @include('partials.baris-hasil', ['jumlah' => $log->total(), 'satuan' => 'catatan', 'keterangan' => 'semua Polda', 'chip' => $chip, 'hapusSemua' => '/admin/log'])
</div>

<section class="card panel admin-users" aria-label="Daftar log aktivitas">
  @if ($log->isEmpty())
    <p class="adc-kosong">Belum ada catatan yang cocok.</p>
  @else
  <div class="table-wrap">
    <table class="tix adc-kartu log-tabel">
      <thead><tr><th scope="col">Waktu</th><th scope="col">Pelaku</th><th scope="col">Tindakan</th><th scope="col">Perubahan</th><th scope="col">Alamat IP</th></tr></thead>
      <tbody>
      @foreach ($log as $baris)
        @php
          $sebelum = (array) ($baris->sebelum ?? []);
          $sesudah = (array) ($baris->sesudah ?? []);
          $kolom = array_unique([...array_keys($sebelum), ...array_keys($sesudah)]);
        @endphp
        <tr>
          <td data-label="Waktu"><time datetime="{{ $baris->waktu?->toIso8601String() }}">{{ \App\Support\Zona::waktu($baris->waktu, 'd M Y, H.i.s') }}</time></td>
          <td data-label="Pelaku">
            @if ($baris->pengguna)
              <strong>{{ trim($baris->pengguna->pangkat.' '.$baris->pengguna->nama) }}</strong><span class="akun-meta">{{ $baris->pengguna->email }}</span>
              @if ($baris->pengguna->satuan)<span class="akun-chip">{{ $baris->pengguna->satuan->nama }}</span>@endif
            @else
              {{-- Jadwal, link penanganan tanpa masuk, atau akun yang sudah dihapus (pengguna_id dikosongkan). --}}
              <strong>Tanpa akun</strong><span class="akun-meta">Sistem atau link penanganan</span>
            @endif
          </td>
          <td data-label="Tindakan">
            <span class="adc-status {{ $kelasAksi($baris->aksi) }}">{{ $namaAksi($baris->aksi) }}</span>
            <span class="akun-meta">{{ ucfirst($namaEntitas($baris->entitas)) }}@if ($baris->entitas_id) #{{ $baris->entitas_id }}@endif</span>
          </td>
          <td data-label="Perubahan">
            @if ($kolom === [])
              <span class="sub">—</span>
            @else
              <details class="log-rinci">
                <summary>{{ count($kolom) }} isian</summary>
                <dl>
                  @foreach ($kolom as $k)
                    <dt>{{ str_replace('_', ' ', $k) }}</dt>
                    <dd>@if (array_key_exists($k, $sebelum))<del>{{ $nilai($sebelum[$k]) }}</del> → @endif{{ array_key_exists($k, $sesudah) ? $nilai($sesudah[$k]) : '(dihapus)' }}</dd>
                  @endforeach
                </dl>
              </details>
            @endif
          </td>
          <td data-label="Alamat IP"><span class="akun-meta">{{ $baris->alamat_ip ?? '—' }}</span></td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
  @endif
  {{ $log->links() }}
</section>
</div>
@endsection
