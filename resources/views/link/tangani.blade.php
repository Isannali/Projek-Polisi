@include('link._kepala', ['judul' => $tiket->nomor])
@php
  $adaRespons = $disposisi->bukti->contains('tahap', 'respons');
  $tertutup = $tiket->status->selesai();
  // Setelah penyelesaian terkirim, form disembunyikan sampai respon dikembalikan atau dibuka kembali.
  $menungguPemeriksaan = $tiket->penyelesaianMenunggu($disposisi);
  $sumber = ($tiket->isu?->sumber ?? collect())->take(10);
  $jenisTindakan = config('ews.jenis_tindakan');
  $satuanSaya = $disposisi->satuan->nama;
  // Magic form: satu tahap tampil sesuai posisi respon, tiap tahap dipecah jadi langkah satu pertanyaan per layar.
  $tahap = match (true) {
      $tertutup => 'tutup',
      ! $menungguPemeriksaan && ! $adaRespons => 'respons',
      ! $menungguPemeriksaan => 'selesai',
      // Hasil cek yang belum final (mis. Belum terverifikasi) boleh dikoreksi supaya respon bisa diajukan.
      $bisaHasilCek && ! in_array($hasilCek?->hasil, \App\Models\HasilCek::HASIL_FINAL, true) => 'hasil',
      default => 'menunggu',
  };
  $posisi = ['respons' => 0, 'selesai' => 1, 'hasil' => 2, 'menunggu' => 3, 'tutup' => 4][$tahap];
  $galatHasil = $errors->has('hasil') || $errors->has('alasan');
  // Galat ubah bukti/kirim ulang tampil di "Bukti Anda", bukan di langkah unggah.
  $galatUbah = $errors->first('ubah') ?: $errors->first('berkas') ?: $errors->first('tautan');
  $galatKirim = $errors->any() && ! $galatHasil && ! $galatUbah;
  $pilihanHasil = array_diff_key(\App\Models\HasilCek::LABEL, ['salah_wilayah' => true]);
@endphp
@if (session('status'))<p class="berhasil" role="status">{{ session('status') }}</p>@endif
<section>
  <small>{{ $tiket->nomor }} · dari {{ $tiket->satuanTujuan->nama }}</small>
  <h1>{{ $tiket->ringkasan }}</h1>
  @if ($tiket->status === \App\Enums\StatusTiket::Dikembalikan)
    <p class="galat" role="alert"><b>Tiket dikembalikan oleh pemeriksa.</b> Alasan: {{ rtrim($alasanKembali, " .") }}. Ganti foto atau tautan yang salah di "Bukti Anda", lalu tekan "Kirim ulang ke pemeriksa". Anda juga bisa mengunggah bukti baru.</p>
  @endif
  <section id="perintah" class="perintah" aria-labelledby="perintah-judul">
    <h2 id="perintah-judul">Perintah untuk Anda</h2>
    @if ($errors->has('perintah') || $errors->has('teks') || $errors->has('komentar'))<p class="galat" role="alert">{{ $errors->first('perintah') ?: ($errors->first('teks') ?: $errors->first('komentar')) }}</p>@endif
    @if ($disposisi->perintah->isEmpty())
      <p class="instruksi">{{ $disposisi->instruksi ?: 'Silakan segera tanggapi laporan berikut ini.' }}</p>
    @endif
    @foreach ($disposisi->perintah as $p)
      <div class="perintah-kartu">
        <div class="perintah-kepala">
          <p>{{ $p->teks }}</p>
          @unless ($p->selesai_pada)
            <form method="post" action="/p/{{ $token }}/perintah/{{ $p->id }}/hapus" onsubmit="return confirm('Hapus langkah ini?')">@csrf<button type="submit" class="perintah-hapus">Hapus</button></form>
          @endunless
        </div>
        @if ($p->ditambah_penerima)<small class="perintah-label">Ditambahkan penerima</small>@endif
        @if ($p->selesai_pada)
          <p class="perintah-selesai">✓ Sudah dilaksanakan {{ \App\Support\Zona::waktu($p->selesai_pada, 'd M, H.i') }}</p>
        @endif
        @foreach ($p->komentar as $k)
          <p class="perintah-komentar"><small>{{ \App\Support\Zona::waktu($k->created_at, 'd M, H.i') }} · {{ $k->penulis }}</small><br>{{ $k->teks }}</p>
        @endforeach
        @if ($p->selesai_pada)
          <details class="perintah-tulis">
            <summary>Tulis komentar</summary>
            <form method="post" action="/p/{{ $token }}/perintah/{{ $p->id }}/komentar">@csrf
              <textarea name="komentar" rows="2" maxlength="1000" required placeholder="Tulis komentar" aria-label="Tulis komentar"></textarea>
              <button type="submit" class="perintah-tombol perintah-sekunder">Kirim komentar</button>
            </form>
          </details>
        @else
          <form method="post" action="/p/{{ $token }}/perintah/{{ $p->id }}">@csrf
            <textarea name="komentar" rows="2" maxlength="1000" placeholder="Komentar (opsional)" aria-label="Komentar (opsional)"></textarea>
            <div class="perintah-baris">
              <button type="submit" class="perintah-tombol">Sudah dilaksanakan</button>
              <button type="submit" class="perintah-tombol perintah-sekunder" formaction="/p/{{ $token }}/perintah/{{ $p->id }}/komentar">Kirim komentar saja</button>
            </div>
          </form>
        @endif
      </div>
    @endforeach
    <form method="post" action="/p/{{ $token }}/perintah" class="perintah-kartu">@csrf
      <div class="perintah-baris">
        <input type="text" name="teks" maxlength="300" required placeholder="Langkah baru" aria-label="Tambah langkah">
        <button type="submit" class="perintah-tombol perintah-sekunder">Tambah langkah</button>
      </div>
    </form>
  </section>
  <dl>
    <div><dt>Ditujukan kepada</dt><dd>{{ $disposisi->penerima() }}</dd></div>
    <div><dt>Status tiket</dt><dd>{{ $tiket->status->label() }}</dd></div>
    <div><dt>Batas respons</dt><dd>{{ $tiket->sla_batas_at ? $tiket->sla_batas_at->copy()->timezone(\App\Support\Zona::nama())->translatedFormat('d M Y H:i').' '.\App\Support\Zona::label() : ($tiket->labelJeda() ?? 'Belum ditetapkan') }}</dd></div>
  </dl>
  <ol class="mf-jejak" aria-label="Kemajuan penanganan">
    @foreach (['Respons', 'Penyelesaian', 'Hasil cek', 'Diperiksa'] as $i => $label)
      <li class="{{ $i < $posisi ? 'is-selesai' : ($i === $posisi ? 'is-aktif' : '') }}" @if ($i === $posisi) aria-current="step" @endif><span>{{ $label }}</span></li>
    @endforeach
  </ol>
</section>

@if ($tahap === 'respons')
  <form method="post" action="/p/{{ $token }}/bukti" enctype="multipart/form-data" class="mf" data-magic>
    @csrf
    <input type="hidden" name="tahap" value="respons">
    <section class="mf-langkah" data-langkah aria-labelledby="mf-cek">
      <p class="mf-no">Langkah 1 dari 2</p>
      <h2 id="mf-cek">Cek laporannya</h2>
      <p>Baca postingan yang dilaporkan dan pastikan lokasinya di wilayah {{ $satuanSaya }}.</p>
      @include('link._sumber')
      <div class="mf-aksi">
        <button type="button" data-lanjut>Ya, wilayah kami</button>
        @if ($bisaSalahWilayah)<button type="button" class="mf-sekunder" data-buka="mf-wilayah">Bukan wilayah kami</button>@endif
      </div>
    </section>
    <section class="mf-langkah" data-langkah aria-labelledby="mf-balas">
      <p class="mf-no">Langkah 2 dari 2</p>
      <h2 id="mf-balas">Komen di postingan, lalu unggah tangkapan layarnya</h2>
      <p>Buka postingan dan tulis komentar Anda. Ambil tangkapan layar komentar itu, lalu unggah di sini. Tindakan dan foto hasilnya dikirim sesudahnya.</p>
      @include('link._templat')
      @if ($tautanUtama = $sumber->first()?->tautanPublik())<a class="mf-tautan" href="{{ $tautanUtama }}" target="_blank" rel="noopener noreferrer">Buka postingan untuk berkomentar ↗</a>@endif
      @if ($errors->has('aksi'))<p class="galat" role="alert">{{ $errors->first('aksi') }}</p>@endif
      @include('tiket.bukti-postingan', ['sumber' => $sumber])
      <div class="mf-aksi">
        <button type="submit">Sudah saya komen</button>
        <button type="button" class="mf-sekunder" data-kembali>Kembali</button>
      </div>
    </section>
  </form>
  @if ($bisaSalahWilayah)
    <section id="mf-wilayah" class="mf-cabang" data-cabang aria-labelledby="mf-wilayah-judul">
      <h2 id="mf-wilayah-judul">Bukan wilayah kami</h2>
      <p>Tulis lokasi kejadian yang sebenarnya. Polda akan memindahkan link ke Polres yang benar.</p>
      <form method="post" action="/p/{{ $token }}/hasil-cek">
        @csrf
        <input type="hidden" name="hasil" value="salah_wilayah">
        <label for="alasan-wilayah">Lokasi sebenarnya</label>
        <textarea id="alasan-wilayah" name="alasan" rows="2" maxlength="1000" required placeholder="Contoh: kejadian di Kabupaten Jombang">{{ old('alasan') }}</textarea>
        @if ($galatHasil)<p class="galat" role="alert">{{ $errors->first('hasil') ?: $errors->first('alasan') }}</p>@endif
        <div class="mf-aksi">
          <button type="submit">Kirim ke Polda</button>
          <button type="button" class="mf-sekunder" data-tutup>Batal</button>
        </div>
      </form>
    </section>
  @endif
@elseif ($tahap === 'selesai')
  <form method="post" action="/p/{{ $token }}/bukti" enctype="multipart/form-data" class="mf" data-magic>
    @csrf
    <input type="hidden" name="tahap" value="penyelesaian">
    <section class="mf-langkah" data-langkah aria-labelledby="mf-tindakan">
      <p class="mf-no">Langkah 1 dari 2</p>
      <h2 id="mf-tindakan">Tindakan apa yang sudah dilakukan?</h2>
      <fieldset class="mf-pilihan">
        <legend class="mf-sr">Tindakan</legend>
        @foreach ($jenisTindakan as $kode => $nama)
          <label class="mf-pilih"><input type="radio" name="tindakan" value="{{ $kode }}" required @checked(old('tindakan') === $kode)><span>{{ $nama }}</span></label>
        @endforeach
      </fieldset>
      @error('tindakan')<p class="galat" role="alert">{{ $message }}</p>@enderror
      {{-- Input bernama sama sesudah hidden: bila dicentang, tahap terkirim sebagai respons (tanpa JavaScript pun). --}}
      <label class="mf-centang"><input type="checkbox" name="tahap" value="respons" data-respons-tambahan @checked(old('tahap') === 'respons')> Belum selesai, ini hanya respons tambahan</label>
      <div class="mf-aksi"><button type="button" data-lanjut>Lanjut</button></div>
    </section>
    <section class="mf-langkah" data-langkah aria-labelledby="mf-foto">
      <p class="mf-no">Langkah 2 dari 2</p>
      <h2 id="mf-foto">Unggah foto hasil penanganan</h2>
      <p data-teks-penyelesaian>Setiap postingan butuh minimal satu foto atau berkas. Tautan boleh dikosongkan.</p>
      @if ($galatKirim && ! $errors->has('tindakan'))<p class="galat" role="alert">{{ $errors->first() }}</p>@endif
      @include('tiket.bukti-postingan', ['sumber' => $sumber])
      <label for="komentar">Catatan untuk Polda (boleh kosong)</label>
      <textarea id="komentar" name="komentar" rows="2" maxlength="1000" placeholder="Contoh: pelaku sudah diamankan di Polsek">{{ old('komentar') }}</textarea>
      <div class="mf-aksi">
        <button type="submit">Kirim bukti</button>
        <button type="button" class="mf-sekunder" data-kembali>Kembali</button>
      </div>
    </section>
  </form>
@elseif ($tahap === 'hasil')
  <section class="mf-langkah" aria-labelledby="mf-hasil">
    <p class="mf-no">Langkah terakhir</p>
    <h2 id="mf-hasil">Apa hasil cek di lapangan?</h2>
    <p>Bukti penyelesaian sudah terkirim. Setelah hasil cek dicatat, Polda atau Mabes memeriksa dan menutup tiket.</p>
    <form method="post" action="/p/{{ $token }}/hasil-cek" data-hasil-cek>
      @csrf
      <fieldset class="mf-pilihan">
        <legend class="mf-sr">Hasil cek</legend>
        @foreach ($pilihanHasil as $kode => $label)
          <label class="mf-pilih"><input type="radio" name="hasil" value="{{ $kode }}" required @checked(old('hasil') === $kode) @if (in_array($kode, \App\Models\HasilCek::WAJIB_ALASAN, true)) data-wajib-alasan @endif><span>{{ $label }}</span></label>
        @endforeach
      </fieldset>
      <div data-alasan>
        <label for="alasan">Alasan</label>
        <textarea id="alasan" name="alasan" rows="2" maxlength="1000" placeholder="Wajib untuk Belum terverifikasi dan Di luar kewenangan">{{ old('alasan') }}</textarea>
      </div>
      @if ($galatHasil)<p class="galat" role="alert">{{ $errors->first('hasil') ?: $errors->first('alasan') }}</p>@endif
      <div class="mf-aksi"><button type="submit">Catat hasil cek</button></div>
    </form>
  </section>
@elseif ($tahap === 'menunggu')
  <section aria-labelledby="mf-menunggu">
    <h2 id="mf-menunggu">Menunggu pemeriksaan</h2>
    <p class="berhasil">Bukti sudah terkirim. Status: <strong>{{ $tiket->status->label() }}</strong>. Link ini terbuka lagi bila Polda meminta perbaikan.</p>
    @if ($hasilCek)<p>Hasil cek terakhir: <strong>{{ \App\Models\HasilCek::LABEL[$hasilCek->hasil] ?? $hasilCek->hasil }}</strong></p>@endif
  </section>
@else
  <section aria-labelledby="mf-tutup">
    <h2 id="mf-tutup">Tiket selesai</h2>
    <p class="berhasil">Tiket sudah ditutup. Terima kasih.</p>
    @if ($hasilCek)<p>Hasil cek terakhir: <strong>{{ \App\Models\HasilCek::LABEL[$hasilCek->hasil] ?? $hasilCek->hasil }}</strong></p>@endif
  </section>
@endif

{{-- Hasil cek baru dicatat sesudah tindakan (tahap hasil). Di luar alur utama hanya ada "bukan wilayah kami". --}}
@if ($tahap === 'selesai' && $bisaSalahWilayah)
  <details class="mf-lain" @if ($galatHasil) open @endif>
    <summary>Bukan wilayah kami?</summary>
    @include('link._hasil-cek', ['hanyaWilayah' => true])
  </details>
@endif

@if ($tahap !== 'respons' && ($sumber->isNotEmpty() || $tiket->capture_path))
  <details class="mf-lain">
    <summary>Postingan sumber</summary>
    @include('link._sumber')
  </details>
@endif

@if ($disposisi->bukti->isNotEmpty())
  <section id="bukti-anda" aria-labelledby="bukti-anda-judul">
    <h2 id="bukti-anda-judul">Bukti Anda</h2>
    @if ($galatUbah)<p class="galat" role="alert">{{ $galatUbah }}</p>@endif
    @foreach ($disposisi->bukti as $bukti)
      <article>
        <strong>{{ $bukti->labelTahap() }}</strong> · {{ ucfirst($bukti->jenis) }}
        @if ($bukti->berkas_path && $bukti->jenis === 'foto')<br><img src="/p/{{ $token }}/bukti/{{ $bukti->id }}/berkas?v={{ $bukti->versi() }}" alt="Bukti foto {{ $bukti->id }}" loading="lazy" style="max-width:100%;max-height:240px;border-radius:8px">@endif
        @if ($bukti->berkas_path && $bukti->jenis === 'dokumen')<br><a href="/p/{{ $token }}/bukti/{{ $bukti->id }}/berkas?v={{ $bukti->versi() }}">Unduh dokumen (PDF)</a>@endif
        @foreach ($bukti->daftarTautan() as $tautan)<br><a href="{{ $tautan }}" target="_blank" rel="noopener noreferrer">{{ $tautan }}</a>@endforeach
        @if (! $tertutup && $bukti->berkas_path && $bukti->jenis !== 'video')
          <details><summary>Ganti foto</summary>
            <form method="post" action="/p/{{ $token }}/bukti/{{ $bukti->id }}/berkas" enctype="multipart/form-data">@csrf
              <label for="ganti-{{ $bukti->id }}">Foto pengganti (JPG, PNG, atau PDF, maks. 4 MB)</label>
              <input id="ganti-{{ $bukti->id }}" type="file" name="berkas" accept="image/jpeg,image/png,application/pdf" required>
              <button type="submit">Simpan foto</button>
            </form></details>
        @endif
        @if (! $tertutup && $bukti->tautan)
          <details><summary>Perbaiki tautan</summary>
            <form method="post" action="/p/{{ $token }}/bukti/{{ $bukti->id }}/tautan">@csrf
              <label for="tautan-{{ $bukti->id }}">Tautan yang benar</label>
              <input id="tautan-{{ $bukti->id }}" type="url" name="tautan" value="{{ $bukti->tautan }}" required maxlength="2048">
              <button type="submit">Simpan tautan</button>
            </form></details>
        @endif
      </article>
    @endforeach
    @if ($tiket->status === \App\Enums\StatusTiket::Dikembalikan && ! $menungguPemeriksaan && $disposisi->bukti->contains(fn ($b) => $b->tahap === 'penyelesaian'))
      <form method="post" action="/p/{{ $token }}/kirim-ulang">@csrf
        <div class="mf-aksi"><button type="submit">Kirim ulang ke pemeriksa</button></div>
      </form>
    @endif
  </section>
@endif

<details class="mf-lain" @if (in_array($tahap, ['menunggu', 'tutup'], true)) open @endif>
  <summary>Riwayat bukti ({{ $disposisi->bukti->count() }})</summary>
  <h2>Bukti dari satuan Anda</h2>
  @forelse ($disposisi->bukti as $bukti)
    <article><strong>{{ $bukti->labelTahap() }}</strong> · {{ ucfirst($bukti->jenis) }} · {{ $bukti->waktu->copy()->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i') }} · {{ $bukti->nama_pengunggah }}@if ($bukti->tindakan) · Tindakan: {{ $jenisTindakan[$bukti->tindakan] ?? $bukti->tindakan }}@endif @if ($bukti->komentar)<br>“{{ $bukti->komentar }}”@endif @foreach ($bukti->daftarTautan() as $tautan)<br><a href="{{ $tautan }}" target="_blank" rel="noopener noreferrer">{{ $tautan }}</a>@endforeach</article>
  @empty<p>Belum ada bukti.</p>@endforelse
</details>

<script>
(() => {
  // Magic form: satu langkah tampil sekaligus. Tanpa JavaScript semua langkah tampil berurutan dan tetap bisa dikirim.
  document.querySelectorAll('[data-magic]').forEach((form) => {
    const langkah = [...form.querySelectorAll('[data-langkah]')];
    if (langkah.length < 2) return;
    let aktif = 0;
    const tampil = (n, fokus) => {
      aktif = Math.max(0, Math.min(n, langkah.length - 1));
      langkah.forEach((l, i) => { l.hidden = i !== aktif; });
      if (!fokus) return;
      const judul = langkah[aktif].querySelector('h2');
      judul.tabIndex = -1;
      judul.focus({ preventScroll: true });
      langkah[aktif].scrollIntoView({ block: 'start', behavior: 'smooth' });
    };
    form.addEventListener('click', (e) => {
      if (e.target.closest('[data-lanjut]')) {
        const salah = [...langkah[aktif].querySelectorAll('input, select, textarea')].find((x) => !x.checkValidity());
        if (salah) salah.reportValidity(); else tampil(aktif + 1, true);
      }
      if (e.target.closest('[data-kembali]')) tampil(aktif - 1, true);
    });
    const galat = langkah.findIndex((l) => l.querySelector('.galat'));
    tampil(galat >= 0 ? galat : 0, galat >= 0);
  });

  // Cabang "Bukan wilayah kami" menggantikan alur utama sampai dibatalkan.
  const alur = document.querySelector('[data-magic]');
  document.querySelectorAll('[data-cabang]').forEach((c) => {
    const adaGalat = !!c.querySelector('.galat');
    c.hidden = !adaGalat;
    if (adaGalat && alur) alur.hidden = true;
  });
  document.addEventListener('click', (e) => {
    const buka = e.target.closest('[data-buka]');
    if (buka) {
      const cabang = document.getElementById(buka.dataset.buka);
      cabang.hidden = false;
      if (alur) alur.hidden = true;
      cabang.querySelector('textarea')?.focus();
    }
    const tutup = e.target.closest('[data-tutup]');
    if (tutup) {
      tutup.closest('[data-cabang]').hidden = true;
      if (alur) { alur.hidden = false; alur.querySelector('[data-langkah]:not([hidden]) h2')?.focus(); }
    }
  });

  // Kirim sekali saja: tombol dikunci begitu form terkirim, supaya ketukan ganda tidak menyimpan bukti dua kali.
  document.querySelectorAll('form').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (e.defaultPrevented) return;
      if (form.dataset.terkirim) { e.preventDefault(); return; }
      form.dataset.terkirim = '1';
      form.querySelectorAll('button[type=submit], button:not([type])').forEach((b) => { b.disabled = true; b.textContent = 'Mengirim…'; });
    });
  });

  // Templat balasan: pilihan dan versi mengisi kotak teks; tombol menyalinnya ke papan klip.
  const tpl = document.querySelector('[data-templat]');
  if (tpl) {
    const data = JSON.parse(tpl.querySelector('[data-tpl-data]').textContent);
    const pilih = tpl.querySelector('[data-tpl-pilih]');
    const lengkap = tpl.querySelector('[data-tpl-lengkap]');
    const teks = tpl.querySelector('[data-tpl-teks]');
    const salin = tpl.querySelector('[data-tpl-salin]');
    const isi = () => { teks.value = data[pilih.value][lengkap.checked ? 'lengkap' : 'singkat']; salin.textContent = 'Salin teks'; };
    pilih.addEventListener('change', isi);
    lengkap.addEventListener('change', isi);
    salin.addEventListener('click', async () => {
      try { await navigator.clipboard.writeText(teks.value); } catch { teks.select(); document.execCommand('copy'); }
      salin.textContent = 'Tersalin';
    });
  }

  // Respons tambahan: tindakan tidak wajib.
  const tambahan = document.querySelector('[data-respons-tambahan]');
  if (tambahan) {
    const atur = () => {
      document.querySelectorAll('input[name="tindakan"]').forEach((r) => { r.required = !tambahan.checked; });
      const teks = document.querySelector('[data-teks-penyelesaian]');
      if (teks) teks.textContent = tambahan.checked ? 'Tempel tautan atau unggah tangkapan layar respons tambahan.' : 'Setiap postingan butuh minimal satu foto atau berkas. Tautan boleh dikosongkan.';
    };
    tambahan.addEventListener('change', atur);
    atur();
  }

  // Hasil cek: kotak alasan muncul dan wajib hanya untuk hasil yang butuh alasan.
  const formHasil = document.querySelector('[data-hasil-cek]');
  if (formHasil) {
    const kotak = formHasil.querySelector('[data-alasan]');
    const alasan = kotak.querySelector('textarea');
    const atur = () => {
      const dipilih = formHasil.querySelector('input[name="hasil"]:checked');
      const wajib = !!dipilih && dipilih.hasAttribute('data-wajib-alasan');
      kotak.hidden = !wajib && !alasan.value;
      alasan.required = wajib;
    };
    formHasil.addEventListener('change', atur);
    atur();
  }
})();
</script>
</main></body></html>
