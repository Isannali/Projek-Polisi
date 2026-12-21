@extends('layouts.app')
@section('gaya-c', '1')

@section('judul', 'Rekap penanganan')
@section('petunjuk', 'Rekap tiket menurut periode dan saringan pilihan Anda. Hasilnya bisa diunduh.')

@push('kepala-akhir')
<link rel="stylesheet" href="/assets/css/feed.css?v={{ filemtime(public_path('assets/css/feed.css')) }}">
<link rel="stylesheet" href="/assets/css/pantau-c.css?v={{ filemtime(public_path('assets/css/pantau-c.css')) }}">
@endpush

@section('isi')
@php
  $levelLabel = ['kritis' => 'Kritis', 'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'];
  $angka = fn ($n) => number_format((int) $n, 0, ',', '.');
  $ringkasan = $hasil['ringkasan'];
  $kueri = request()->query();
  $urlUnduh = fn (string $jenis) => '/laporan/penanganan?'.http_build_query(array_merge($kueri, ['unduh' => $jenis]));
@endphp

<section class="fd-card rp-kartu" aria-label="Saring rekap penanganan">
  <form method="get" action="/laporan/penanganan" class="rp-filter">
    <div class="rp-baris">
      <fieldset class="rp-isian">
        <legend>Periode</legend>
        <div class="rp-segmen">
          <label><input type="radio" name="periode" value="harian" @checked($f['periode'] === 'harian')><span>Harian</span></label>
          <label><input type="radio" name="periode" value="bulanan" @checked($f['periode'] === 'bulanan')><span>Bulanan</span></label>
        </div>
      </fieldset>
      <label class="rp-isian" for="rp-tanggal" data-rp="harian" @if ($f['periode'] !== 'harian') hidden @endif>Tanggal<input id="rp-tanggal" type="date" name="tanggal" value="{{ $f['tanggal']->format('Y-m-d') }}"></label>
      <label class="rp-isian" for="rp-bulan" data-rp="bulanan" @if ($f['periode'] !== 'bulanan') hidden @endif>Bulan<input id="rp-bulan" type="month" name="bulan" value="{{ $f['bulan']->format('Y-m') }}"></label>
      <label class="rp-isian" for="rp-status">Status
        <select id="rp-status" name="status">
          <option value="semua" @selected($f['status'] === 'semua')>Semua</option>
          <option value="sudah" @selected($f['status'] === 'sudah')>Sudah ditangani</option>
          <option value="belum" @selected($f['status'] === 'belum')>Belum ditangani</option>
        </select>
      </label>
      <div class="rp-isian rp-wilayah">@include('partials.filter-wilayah', ['prefix' => 'rp', 'wilayahFilter' => $wilayahFilter])</div>
    </div>
    <div class="rp-baris rp-bawah">
      <fieldset class="rp-isian">
        <legend>Level</legend>
        <div class="rp-cip">
        @foreach ($levelLabel as $kode => $label)
          <label><input type="checkbox" name="level[]" value="{{ $kode }}" @checked(in_array($kode, $f['level'], true))><span>{{ $label }}</span></label>
        @endforeach
        </div>
      </fieldset>
      <div class="rp-aksi">
        <a class="fd-link" href="/laporan/penanganan">Hapus saringan</a>
        <button type="submit" class="fd-btn fd-btn-primary">Terapkan</button>
      </div>
    </div>
  </form>
</section>

<section class="fd-card rp-kartu" aria-label="Hasil rekap penanganan">
  <div class="rp-kepala">
    <div>
      <h2>{{ $hasil['judul'] }}</h2>
      @if ($hasil['filter_teks'] !== '')<p class="pc-catatan">{{ $hasil['filter_teks'] }}</p>@endif
    </div>
    <div class="rp-unduh">
      <a class="fd-btn fd-btn-outline" href="{{ $urlUnduh('pdf') }}">Unduh PDF</a>
      <a class="fd-btn fd-btn-outline" href="{{ $urlUnduh('xlsx') }}">Unduh Excel</a>
    </div>
  </div>
  <dl class="rp-angka">
    <div><dt>Total</dt><dd>{{ $angka($ringkasan['total']) }}</dd></div>
    @foreach ($levelLabel as $kode => $label)
      <div class="rp-{{ $kode }}"><dt>{{ $label }}</dt><dd>{{ $angka($ringkasan['per_level'][$kode] ?? 0) }}</dd></div>
    @endforeach
    <div><dt>Sudah ditangani</dt><dd>{{ $angka($ringkasan['sudah']) }}</dd></div>
    <div><dt>Belum ditangani</dt><dd>{{ $angka($ringkasan['belum']) }}</dd></div>
  </dl>

  @if ($hasil['baris']->isEmpty())
    <p class="rp-kosong">Tidak ada sentimen pada periode dan filter ini.</p>
  @else
    @if ($hasil['terpotong'])<p class="pc-catatan">Hanya {{ $angka($hasil['baris']->count()) }} sentimen pertama yang ditampilkan. Unduh Excel untuk melihat semua baris.</p>@endif
    <div style="overflow-x:auto;max-width:100%">
    <table class="pc-tabel" style="width:100%">
      <thead><tr>
        <th scope="col">Waktu</th><th scope="col">Wilayah</th><th scope="col">Platform</th><th scope="col">Akun</th>
        <th scope="col">Judul / isi</th><th scope="col">Level</th><th scope="col">Uraian hasil pemantauan</th><th scope="col">Status</th><th scope="col">Tautan</th>
      </tr></thead>
      <tbody>
      @foreach ($hasil['baris'] as $b)
        <tr>
          <td data-label="Waktu">{{ \App\Support\Zona::waktu($b['waktu']) }}</td>
          <td data-label="Wilayah">{{ $b['wilayah'] }}</td>
          <td data-label="Platform">{{ $b['platform'] }}</td>
          <td data-label="Akun">{{ $b['akun'] }}</td>
          <td data-label="Judul / isi"><strong>{{ $b['judul'] }}</strong>@if ($b['isi'] !== '')<br><small>{{ $b['isi'] }}</small>@endif</td>
          <td data-label="Level"><span class="badge {{ $b['level']->kelasBadge() }}">{{ $b['level']->label() }}</span></td>
          <td data-label="Uraian hasil pemantauan">{{ $b['uraian'] }}</td>
          <td data-label="Status">@if ($b['tiket_url'])<a href="{{ $b['tiket_url'] }}">{{ $b['status'] }}</a>@else{{ $b['status'] }}@endif</td>
          <td data-label="Tautan">
            @if ($b['tautan_postingan'])<a href="{{ $b['tautan_postingan'] }}" target="_blank" rel="noopener">Postingan</a><br>@endif
            @if ($b['tautan_komentar'])<a href="{{ $b['tautan_komentar'] }}" target="_blank" rel="noopener">Komentar</a><br>@endif
            @if ($b['screenshot_url'])<a href="{{ $b['screenshot_url'] }}" target="_blank" rel="noopener">Screenshot ({{ $b['jumlah_screenshot'] }})</a>@endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>

<style>
.rp-kartu{padding:var(--sp-5) var(--sp-6);margin-bottom:var(--sp-4)}
.rp-filter{display:flex;flex-direction:column;gap:var(--sp-4)}
.rp-baris{display:flex;flex-wrap:wrap;gap:var(--sp-4) var(--sp-5);align-items:flex-end}
.rp-bawah{justify-content:space-between;padding-top:var(--sp-4);border-top:1px solid var(--c-line-2)}
.rp-isian{display:flex;flex-direction:column;gap:var(--sp-2);margin:0;padding:0;border:0;font-size:var(--fs-12);font-weight:var(--fw-judul);color:var(--c-ink-2);min-width:0}
.rp-isian[hidden]{display:none!important}
.rp-isian legend{padding:0;margin-bottom:var(--sp-2)}
.rp-isian input[type=date],.rp-isian input[type=month],.rp-isian select:not([multiple]){min-width:190px;height:var(--h-44);font-size:var(--fs-14);font-weight:var(--fw-label)}
.rp-wilayah:empty{display:none}
.rp-wilayah label{display:flex;flex-direction:column;gap:var(--sp-2)}
.rp-segmen{display:inline-flex;height:var(--h-44);border:1px solid var(--c-line);border-radius:var(--r-md);overflow:hidden;background:#fff}
.rp-segmen label,.rp-cip label{position:relative;margin:0;cursor:pointer}
.rp-segmen input,.rp-cip input{position:absolute;opacity:0;width:1px;height:1px}
.rp-segmen span{display:flex;align-items:center;height:100%;padding:0 var(--sp-5);font-size:var(--fs-14);font-weight:var(--fw-label);color:var(--c-ink)}
.rp-segmen label+label span{border-left:1px solid var(--c-line)}
.rp-segmen input:checked+span{background:var(--c-blue);color:#fff}
.rp-cip{display:flex;flex-wrap:wrap;gap:var(--sp-2)}
.rp-cip span{display:inline-flex;align-items:center;min-height:44px;padding:0 var(--sp-4);border:1px solid var(--c-line);border-radius:var(--r-pill);background:#fff;font-size:var(--fs-13);font-weight:var(--fw-label);color:var(--c-ink)}
.rp-cip input:checked+span{background:var(--c-blue-soft);border-color:var(--c-blue);color:var(--c-navy)}
.rp-segmen input:focus-visible+span,.rp-cip input:focus-visible+span{outline:2px solid var(--c-blue);outline-offset:2px}
.rp-aksi{display:flex;align-items:center;gap:var(--sp-2);margin-left:auto}
.rp-aksi .fd-link{display:inline-flex;align-items:center;min-height:44px;padding:0 var(--sp-3)}
.rp-kepala{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:var(--sp-3);margin-bottom:var(--sp-4)}
.rp-kepala h2{margin:0;font-size:var(--fs-20);line-height:var(--lh-rapat)}
.rp-kepala .pc-catatan{margin:var(--sp-1) 0 0}
.rp-unduh{display:flex;gap:var(--sp-2);flex-wrap:wrap}
.rp-angka{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:var(--sp-3);margin:0 0 var(--sp-4)}
.rp-angka>div{padding:var(--sp-3) var(--sp-4);border:1px solid var(--c-line-2);border-radius:var(--r-md);background:var(--c-bg-2)}
.rp-angka dt{font-size:var(--fs-12);font-weight:var(--fw-label);color:var(--c-ink-2)}
.rp-angka dd{margin:var(--sp-1) 0 0;font-size:var(--fs-20);font-weight:var(--fw-tebal);color:var(--c-ink)}
.rp-kritis{border-left:4px solid var(--c-kritis)!important}.rp-tinggi{border-left:4px solid var(--c-tinggi)!important}.rp-sedang{border-left:4px solid var(--c-sedang)!important}.rp-rendah{border-left:4px solid var(--c-rendah)!important}
.rp-kosong{margin:0;padding:var(--sp-7) var(--sp-4);border:1px dashed var(--c-line);border-radius:var(--r-md);text-align:center;color:var(--c-ink-2)}
@media(max-width:760px){.rp-kartu{padding:var(--sp-4)}.rp-baris>*{width:100%}.rp-isian input,.rp-isian select{width:100%;min-width:0}.rp-aksi{margin-left:0;justify-content:flex-end}}
</style>
<script>
document.querySelectorAll('.rp-segmen input').forEach(r => r.addEventListener('change', () => {
  document.querySelectorAll('[data-rp]').forEach(el => { el.hidden = el.dataset.rp !== r.value; });
}));
</script>
@endsection
