@extends('layouts.app')
@section('gaya-c', '1')
@section('galat-lokal', '1')

@section('judul', 'Poin & tiket')
@section('petunjuk', 'Tabel poin Indeks Kinerja dan aturan hasil penanganan tiket. Bobot urutan sentimen sekarang ada di Sistem › Sentimen. Berlaku untuk semua Polda. Isi angkanya, klik Minta saran untuk melihat dampaknya pada data yang ada sekarang, lalu Simpan bila sudah yakin.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/admin-c.css?v={{ filemtime(public_path('assets/css/admin-c.css')) }}">
@endpush

@section('isi')
@php
  $levelNama = ['rendah' => 'Rendah', 'sedang' => 'Sedang', 'tinggi' => 'Tinggi', 'kritis' => 'Kritis'];
  $tanyaHasil = [
    'gagal_dari_bawah' => ['Tiket yang dibuat saat Rendah atau Sedang dihitung gagal bila sentimennya naik ke', ['tinggi' => 'Tinggi atau Kritis', 'kritis' => 'Kritis saja (naik ke Tinggi tetap dihitung berhasil)']],
    'berhasil_kritis' => ['Tiket yang dibuat saat Kritis dihitung berhasil bila saat ditutup sentimennya turun sampai', ['rendah' => 'Rendah', 'sedang' => 'Sedang atau lebih rendah', 'tinggi' => 'Tinggi atau lebih rendah']],
    'berhasil_tinggi' => ['Tiket yang dibuat saat Tinggi dihitung berhasil bila saat ditutup sentimennya turun sampai', ['rendah' => 'Rendah', 'sedang' => 'Sedang atau lebih rendah']],
  ];
  $bagianPoin = [
    'respons' => ['Poin respons', 'Dihitung sejak tiket ditugaskan sampai diajukan; masa menunggu validasi tidak dihitung. Untuk penerima link penanganan, dihitung sampai bukti pertama.', 'Ditutup sebelum', 'Lebih lama dari baris terakhir'],
    'selesai' => ['Poin penyelesaian', 'Untuk satuan penerima link penanganan, dihitung sampai bukti penyelesaian.', 'Selesai paling lama', 'Lewat dari baris terakhir atau tidak selesai'],
  ];
@endphp
<div class="pg-admin-params adc-rapat">
  <nav class="fd-pills adc-lompat" aria-label="Kelompok setelan">
    <a class="fd-pill" href="#at-poin">Tabel poin</a>
    <a class="fd-pill" href="#at-hasil">Hasil penanganan</a>
  </nav>

  @foreach (['poin' => ['Tabel poin Indeks Kinerja', 'Berlaku sejak disimpan. Poin tiket yang sudah ditutup dan angka periode yang sudah lewat tidak berubah.'],
             'hasil' => ['Aturan hasil penanganan', 'Berlaku untuk tiket yang ditutup sejak disimpan. Tiket yang sudah ditutup sebelumnya tetap dengan hasil lamanya.']] as $jenis => [$judul, $sub])
  <section class="card panel adc-grup" id="at-{{ $jenis }}" aria-labelledby="at-{{ $jenis }}-judul">
    <div class="panel-head"><div><h3 id="at-{{ $jenis }}-judul">{{ $judul }}</h3><p class="sub">{{ $sub }}</p></div></div>
    @error($jenis)<div class="callout bad" role="alert">{{ $message }}</div>@enderror
    <form method="post" action="/admin/aturan/{{ $jenis }}">
      @csrf
      @if ($jenis === 'poin')
        @foreach ($bagianPoin as $b => [$nama, $ket, $kolom, $lewat])
          <h4>{{ $nama }}</h4>
          <p class="sub">{{ $ket }}</p>
          <table class="at-tabel">
            <thead><tr><th scope="col">{{ $kolom }}</th><th scope="col">Poin</th></tr></thead>
            <tbody>
              @foreach ($poin[$b] as $i => $baris)
                <tr>
                  <td><span class="adc-isian"><input type="number" name="poin[{{ $b }}][{{ $i }}][menit]" value="{{ old("poin.$b.$i.menit", $baris['menit']) }}" min="1" max="43200" step="1" required inputmode="numeric" aria-label="{{ $kolom }}, baris {{ $i + 1 }}, dalam menit"><span class="adc-akhiran" aria-hidden="true">menit</span></span></td>
                  <td><span class="adc-isian"><input type="number" name="poin[{{ $b }}][{{ $i }}][poin]" value="{{ old("poin.$b.$i.poin", $baris['poin']) }}" min="-100" max="100" step="1" required aria-label="Poin baris {{ $i + 1 }}"><span class="adc-akhiran" aria-hidden="true">poin</span></span></td>
                </tr>
              @endforeach
              <tr>
                <td>{{ $lewat }}</td>
                <td><span class="adc-isian"><input type="number" name="poin[{{ $b }}_lewat]" value="{{ old("poin.{$b}_lewat", $poin[$b.'_lewat']) }}" min="-100" max="100" step="1" required aria-label="Poin bila {{ lcfirst($lewat) }}"><span class="adc-akhiran" aria-hidden="true">poin</span></span></td>
              </tr>
            </tbody>
          </table>
        @endforeach
      @else
        <div class="at-isi">
          @foreach ($tanyaHasil as $k => [$tanya, $pilihan])
            <label class="at-pilih" for="at-hasil-{{ $k }}">{{ $tanya }}
              <select id="at-hasil-{{ $k }}" name="hasil[{{ $k }}]">
                @foreach ($pilihan as $nilai => $teks)<option value="{{ $nilai }}" @selected(old('hasil.'.$k, $hasil[$k]) === $nilai)>{{ $teks }}</option>@endforeach
              </select>
            </label>
          @endforeach
        </div>
      @endif
      <div class="at-aksi">
        <button class="fd-btn-outline" formaction="/admin/aturan/{{ $jenis }}/saran">Minta saran</button>
        <button class="fd-btn fd-btn-primary" onclick="return confirm('Simpan setelan ini? Berlaku langsung untuk semua Polda.')">Simpan</button>
      </div>
    </form>

    @include('admin._saran-aturan')
  </section>
  @endforeach
</div>
@endsection
