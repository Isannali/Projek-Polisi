{{-- Kelompok setelan yang dipilih ($kodeGrup), dipakai di tab-tab Sistem. Butuh $parameter dari ParameterService::daftar(). --}}
@php
  // Parameter dikelompokkan menurut yang diaturnya, supaya admin tidak perlu membaca 27 baris untuk menemukan satu.
  $grup = [
      'tiket' => ['Penanganan tiket', 'Batas waktu dan pengingat untuk satuan penerima tiket dan Command Center.', ['sla_jam', 'sla_peringatan_menit', 'tiket_batas_menit']],
      'level' => ['Tayangan dan kata berisiko', 'Dipakai menghitung skor dan memilih postingan yang komentarnya dibaca.', ['ews_kritis', 'ews_tinggi', 'ews_sedang', 'kata_berisiko', 'kritis_tayangan', 'tinggi_tayangan', 'kritis_negatif_persen']],
      'sentimen' => ['Sentimen', 'Batas skor yang dibaca sebagai negatif atau positif.', ['sentimen_ambang_negatif', 'sentimen_ambang_positif']],
      'komentar' => ['Komentar', 'Pengambilan dan pembacaan komentar di postingan.', ['komentar_aktif', 'komentar_kritis_persen', 'komentar_tinggi_persen', 'komentar_sedang_persen', 'komentar_minimal', 'komentar_per_postingan', 'komentar_maks_per_postingan', 'komentar_anggaran_bulanan_idr', 'komentar_postingan_per_putaran']],
      'ambil' => ['Pengaturan pengambilan', 'Wilayah dan jumlah hasil tiap pengambilan.', ['wilayah_pengambilan', 'ews_baru_per_jam', 'apify_maks_item', 'mention_akun_per_putaran', 'ews_pantau_maks', 'ews_live_komentar']],
      'kredit' => ['Batas kredit', 'Batas pemakaian kredit per bulan, per hari, dan per pengambilan.', ['kredit_paket', 'apify_anggaran_bulanan_idr', 'apify_batas_harian_usd', 'apify_batas_per_run_usd', 'apify_kurs_idr_per_usd']],
      'autonomus' => ['Batas harian', 'Batas pemakaian Autonomus per hari.', ['ai_kuota_harian']],
      'retensi' => ['Penyimpanan data', 'Berapa lama konten media sosial disimpan di SAS.', ['retensi_aktif', 'retensi_konten_hari']],
  ];
  // Disembunyikan; nilainya tetap dipakai. bonus_kolaborasi: notulen rapat. Sisanya tidak lagi menentukan level sejak level dari peringkat (16 Des 2026).
  $semua = collect($parameter)->reject(fn ($p) => in_array($p['kunci'], ['bonus_kolaborasi', 'ews_kritis', 'ews_tinggi', 'ews_sedang', 'kritis_tayangan', 'komentar_minimal'], true))->keyBy('kunci');
  $terpakai = collect($grup)->flatMap(fn ($g) => $g[2]);
  $lainnya = $semua->keys()->diff($terpakai)->values()->all();
  if ($lainnya !== []) {
      $grup['lainnya'] = ['Lainnya', 'Setelan lain.', $lainnya];
  }
  $bulanDepan = now()->addMonthNoOverflow()->startOfMonth()->locale('id')->translatedFormat('j F Y');
  $tampil = collect($grup)->only($kodeGrup)->filter(fn ($g) => collect($g[2])->contains(fn ($k) => $semua->has($k)));
@endphp
@if ($tampil->isNotEmpty())
  <p class="callout info" role="note">Setelan <span class="adc-lencana is-bulan">Sekali sebulan</span> terkunci sampai bulan depan setelah disimpan. Berlaku untuk semua satuan.</p>
  @if (! ($tanpaGalat ?? false) && $errors->hasAny(['parameter', 'nilai']))
    <div class="callout bad" role="alert">{{ $errors->first('parameter') ?: $errors->first('nilai') }}</div>
  @endif
  @foreach ($tampil as $kode => [$judul, $penjelasan, $kunci])
    @php
      $isi = collect($kunci)->filter(fn ($k) => $semua->has($k))->map(fn ($k) => $semua[$k]);
    @endphp
    @continue($isi->isEmpty())
    <section class="card panel adc-grup" id="grup-{{ $kode }}" aria-labelledby="judul-grup-{{ $kode }}">
      <div class="panel-head">
        <div>
          <h3 id="judul-grup-{{ $kode }}">{{ $judul }}</h3>
          <p class="sub">{{ $penjelasan }}</p>
        </div>
      </div>
      @foreach ($isi as $p)
        @php
          $bebas = ! empty($p['bebas']);
          $terkunci = ! $bebas && $p['diubah_periode'] === now()->format('Y-m');
          $lebar = $p['tipe'] === 'teks';
          $akhiran = in_array($p['tipe'], ['int', 'desimal'], true) && mb_strlen($p['satuan']) <= 12 ? $p['satuan'] : null;
          $idIsian = 'param-'.$p['kunci'];
        @endphp
        <div class="adc-param{{ $lebar ? ' is-lebar' : '' }}">
          <div>
            <label class="adc-param-judul" for="{{ $idIsian }}">{{ $p['label'] }}</label>
            <span class="adc-bantu">{{ $p['keterangan'] }}</span>
            <span class="adc-param-meta">
              <span class="adc-lencana {{ $bebas ? 'is-bebas' : ($terkunci ? 'is-kunci' : 'is-bulan') }}">{{ $bebas ? 'Kapan saja' : ($terkunci ? 'Terkunci sampai '.$bulanDepan : 'Sekali sebulan') }}</span>
              @if ($p['diubah_periode'])<span>Terakhir diubah {{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $p['diubah_periode'])->locale('id')->translatedFormat('F Y') }}</span>@endif
            </span>
          </div>
          <form method="post" action="/admin/parameter/{{ $p['kunci'] }}" class="adc-param-form" data-param
            onsubmit="return confirm({{ \Illuminate\Support\Js::from($bebas ? 'Simpan '.$p['label'].'? Bisa diubah lagi kapan saja.' : 'Simpan '.$p['label'].'? Setelan ini terkunci sampai '.$bulanDepan.' setelah disimpan.') }})">
            @csrf
            <div class="adc-isian">
              @if ($p['tipe'] === 'bool')
                <select id="{{ $idIsian }}" name="nilai" @disabled($terkunci)>
                  <option value="1" @selected($p['nilai'])>Ya</option>
                  <option value="0" @selected(! $p['nilai'])>Tidak</option>
                </select>
              @elseif ($lebar)
                <textarea id="{{ $idIsian }}" name="nilai" rows="4" maxlength="{{ $p['max'] }}" required aria-describedby="{{ $idIsian }}-satuan" onkeydown="if(event.key==='Enter')event.preventDefault()" @disabled($terkunci)>{{ $p['nilai'] }}</textarea>
              @else
                <input id="{{ $idIsian }}" type="number" name="nilai" value="{{ $p['nilai'] }}" step="{{ $p['tipe'] === 'desimal' ? '0.01' : '1' }}" min="{{ $p['min'] }}" max="{{ $p['max'] }}" required inputmode="{{ $p['tipe'] === 'desimal' ? 'decimal' : 'numeric' }}" @disabled($terkunci)>
              @endif
              @if ($akhiran)<span class="adc-akhiran" aria-hidden="true">{{ $akhiran }}</span>@endif
            </div>
            <button class="fd-btn fd-btn-primary" data-simpan @disabled($terkunci)>Simpan</button>
            @if ($lebar)<span class="adc-bantu" id="{{ $idIsian }}-satuan">Isi: {{ $p['satuan'] }}</span>@endif
          </form>
        </div>
      @endforeach
    </section>
  @endforeach
<script>
// Tombol Simpan aktif hanya setelah nilai diubah, supaya jelas parameter mana yang belum tersimpan.
document.querySelectorAll('[data-param]').forEach((form) => {
  const isian = form.querySelector('[name="nilai"]');
  const tombol = form.querySelector('[data-simpan]');
  if (!isian || isian.disabled) return;
  const awal = isian.value;
  const atur = () => {
    const berubah = isian.value !== awal;
    tombol.disabled = !berubah;
    form.closest('.adc-param').classList.toggle('is-berubah', berubah);
  };
  isian.addEventListener('input', atur);
  isian.addEventListener('change', atur);
  atur();
});
</script>
@endif
