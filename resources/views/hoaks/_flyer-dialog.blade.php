{{--
  Dialog editor e-flyer, dipakai di halaman tiket dan /hoaks/{id}. Formulir kiri, pratinjau langsung kanan (flyer-hoaks.js);
  di ponsel layar penuh dengan pilihan Edit | Pratinjau. $kembali = 'tiket' bila disimpan dari halaman tiket.
--}}
@php
  $tersimpan = $klarifikasi->exists;
  $urlResmi = route('hoaks.resmi', $tiket->id);
  // Judul atau ringkasan yang sudah diawali "HOAKS:" tidak diberi awalan ganda.
  $tanpaAwalan = fn (?string $teks) => preg_replace('/^\s*hoaks\s*:\s*/iu', '', (string) $teks);
  $teksSalin = $tersimpan ? "HOAKS: ".$tanpaAwalan($klarifikasi->klaim ?: $tiket->ringkasan)."\n\nFAKTANYA: ".$tanpaAwalan($klarifikasi->judul)."\n".$klarifikasi->fakta
    .($publikasi->has(\App\Models\KlarifikasiPublikasi::KANAL_RESMI) ? "\n\nInfo resmi: ".$urlResmi : '')
    ."\n\n".($klarifikasi->ajakan ?: 'Cek fakta · laporkan hoaks · sebarkan kebenaran') : '';
  $galatFlyer = collect(['judul', 'fakta', 'klaim', 'ajakan', 'teks_flyer'])->map(fn ($k) => $errors->first($k))->filter()->implode(' ');
@endphp
<dialog class="hk-dialog" id="hk-flyer-dialog" aria-labelledby="hk-dlg-judul" data-flyer-dialog @if (old('judul') !== null) data-buka @endif>
  <form method="post" action="/hoaks/{{ $tiket->id }}" class="pg-hoaks hk-dlg" data-flyer-form data-pratinjau="/hoaks/{{ $tiket->id }}/flyer-pratinjau" data-tampil="edit">
    @csrf
    @if (($kembali ?? null) === 'tiket')<input type="hidden" name="kembali" value="tiket">@endif

    <header class="hk-dlg-kepala">
      <h2 id="hk-dlg-judul">{{ $tersimpan ? 'Ubah e-flyer klarifikasi' : 'Buat e-flyer klarifikasi' }}</h2>
      <span class="hk-pil {{ $tersimpan ? 'is-ada' : 'is-belum' }}" data-flyer-label role="status" aria-live="polite">{{ $tersimpan ? 'Tersimpan' : 'Belum disimpan' }}</span>
      <button type="button" class="fd-btn-outline hk-dlg-tutup" data-flyer-tutup>Tutup</button>
    </header>

    <div class="hk-dlg-pilih" role="tablist" aria-label="Tampilan">
      <button type="button" role="tab" aria-selected="true" data-flyer-tampil="edit">Edit</button>
      <button type="button" role="tab" aria-selected="false" data-flyer-tampil="pratinjau">Pratinjau</button>
    </div>

    <div class="hk-dlg-badan">
      <div class="hk-dlg-form">
        @if ($galatFlyer)<p class="hk-dlg-galat" role="alert">{{ $galatFlyer }}</p>@endif
        <label class="hk-field">Judul
          <input class="fld" name="judul" maxlength="200" required value="{{ old('judul', $klarifikasi->judul) }}">
        </label>
        <label class="hk-field">Fakta sebenarnya
          <textarea class="fld" name="fakta" rows="5" maxlength="2000" required placeholder="Tulis fakta hasil verifikasi. Contoh: Video tersebut rekaman lama dari kejadian lain, bukan kejadian hari ini.">{{ old('fakta', $klarifikasi->fakta) }}</textarea>
        </label>
        <label class="hk-field">Klaim yang beredar
          <textarea class="fld" name="klaim" rows="3" maxlength="500" placeholder="{{ $klaimOtomatis }}">{{ old('klaim', $klarifikasi->klaim) }}</textarea>
          <span class="sub">Kosongkan untuk memakai ringkasan otomatis dari postingan.</span>
        </label>
        <label class="hk-field">Ajakan di kaki poster
          <input class="fld" name="ajakan" maxlength="120" value="{{ old('ajakan', $klarifikasi->ajakan) }}" placeholder="Cek fakta · laporkan hoaks · sebarkan kebenaran">
        </label>
        <input type="hidden" name="tampil_gambar" value="0">
        <label class="hk-cek"><input type="checkbox" name="tampil_gambar" value="1" @checked(old('tampil_gambar', $klarifikasi->tampil_gambar ?? true))> Tampilkan gambar postingan</label>
        @unless ($adaGambar)<span class="sub hk-dlg-catat">Belum ada gambar postingan atau capture untuk tiket ini.</span>@endunless
        <details class="hk-teks-flyer" @if (array_filter((array) $klarifikasi->teks_flyer)) open @endif>
          <summary>Teks lain di poster</summary>
          <span class="sub">Kosongkan untuk memakai teks bawaan.</span>
          @foreach ([
            'satuan' => ['Nama satuan', 60, $tiket->satuanTujuan->nama],
            'instansi' => ['Baris instansi', 60, null],
            'sub' => ['Subjudul', 60, null],
            'stempel' => ['Tulisan stempel', 14, null],
            'label_beredar' => ['Label platform', 60, null],
            'beredar' => ['Platform beredar', 60, $platformOtomatis],
            'label_tanggal' => ['Label tanggal', 60, null],
            'label_klaim' => ['Label klaim', 60, null],
            'label_fakta' => ['Label fakta', 60, null],
            'label_kaki' => ['Label di atas tautan', 60, null],
          ] as $kunci => [$label, $maks, $bawaan])
            <label class="hk-field">{{ $label }}
              <input class="fld" name="teks_flyer[{{ $kunci }}]" maxlength="{{ $maks }}" value="{{ old('teks_flyer.'.$kunci, $klarifikasi->teks_flyer[$kunci] ?? '') }}" placeholder="{{ $bawaan ?? \App\Services\Hoaks\FlyerHoaks::TEKS[$kunci] }}">
            </label>
          @endforeach
        </details>
      </div>

      <div class="hk-dlg-pratinjau">
        <div class="hk-fl-pratinjau" data-flyer-bingkai>
          <img src="{{ $tersimpan ? '/hoaks/'.$tiket->id.'/flyer.png?v='.$klarifikasi->updated_at?->timestamp : '/hoaks/'.$tiket->id.'/flyer-pratinjau' }}" width="1080" height="1350" alt="Pratinjau e-flyer klarifikasi" data-flyer-img loading="lazy">
        </div>
        @if ($tersimpan)
          <div class="hk-dlg-unduh">
            <a class="fd-btn-outline" href="/hoaks/{{ $tiket->id }}/flyer.png" download="klarifikasi-{{ $tiket->nomor }}.png">Unduh PNG</a>
            <a class="fd-btn-outline" href="/hoaks/{{ $tiket->id }}/flyer" target="_blank" rel="noopener">Cetak / PDF</a>
            <button type="button" class="fd-btn-outline" data-flyer-salin>Salin teks</button>
          </div>
          <p class="hk-dlg-info" data-flyer-salin-status role="status" aria-live="polite"></p>
          <textarea class="fld hk-fl-teks" rows="6" readonly hidden aria-label="Teks klarifikasi" data-flyer-salin-teks>{{ $teksSalin }}</textarea>
        @endif
      </div>
    </div>

    <footer class="hk-dlg-kaki">
      <p class="hk-dlg-info" data-flyer-catatan>{{ $tersimpan ? 'Poster berubah saat Anda mengetik.' : 'Poster berubah saat Anda mengetik. Simpan agar bisa diunduh dan dicetak.' }}</p>
      <button type="button" class="fd-btn-outline" data-flyer-tutup>Batal</button>
      <button type="submit" class="fd-btn fd-btn-primary">{{ $tersimpan ? 'Simpan perubahan' : 'Simpan e-flyer' }}</button>
    </footer>
  </form>
</dialog>
