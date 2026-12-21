@php
  $semuaBukti = $tiket->bukti->sortBy('waktu')->values();
  $buktiAkhir = $semuaBukti->where('tahap', 'penyelesaian');
  $adaBerkasAkhir = $buktiAkhir->contains(fn ($b) => filled($b->berkas_path));
  $adaTindakanAkhir = $buktiAkhir->contains(fn ($b) => array_key_exists((string) $b->tindakan, config('ews.jenis_tindakan')));
  [$chipAkhir, $kelasAkhir] = $buktiAkhir->isEmpty() ? ['Belum ada', ''] : ($adaBerkasAkhir && $adaTindakanAkhir ? ['Lengkap', 'is-ok'] : ['Belum lengkap', 'is-sebagian']);
  $kunciAkhir = $bolehBukti && ! $bolehPenyelesaian;
  $kolomBukti = [
    'respons' => ['Respons awal', $semuaBukti->where('tahap', '!=', 'penyelesaian'), 'Balas di postingan sebagai tanda aduan diterima.', $adaRespons ? 'Sudah ada' : 'Belum ada', $adaRespons ? 'is-ok' : '',
      [['Tautan balasan atau tangkapan layar', $adaRespons]]],
    'penyelesaian' => ['Penyelesaian', $buktiAkhir, 'Bukti tindakan kepolisian di lapangan.', $kunciAkhir ? 'Terkunci' : $chipAkhir, $kunciAkhir ? 'is-kunci' : $kelasAkhir,
      [['Jenis tindakan', $adaTindakanAkhir], ['Foto/berkas di tiap postingan', $adaBerkasAkhir]]],
  ];
  $ikonPlatform = ['TikTok' => 'tiktok', 'Instagram' => 'instagram', 'Facebook' => 'facebook', 'X' => 'x', 'YouTube' => 'youtube'];
@endphp
<h3 id="tk-evidence-title" class="fd-sr">Bukti penanganan</h3>
<div class="tk-bukti-dua" id="tk-unggah">
  @foreach ($kolomBukti as $tahapKolom => [$judulKolom, $daftarKolom, $ketKolom, $statusKolom, $kelasStatus, $syaratKolom])
    <section class="tk-ref-card tk-bukti-tahap-kartu tk-tahap-kartu" aria-labelledby="tk-bukti-{{ $tahapKolom }}-judul">
      <div class="tk-bukti-tahap-kepala"><span class="tk-tahap-no" aria-hidden="true">{{ $loop->iteration }}</span><h3 id="tk-bukti-{{ $tahapKolom }}-judul" class="tk-ref-heading">{{ $judulKolom }}</h3><span class="tk-bukti-status {{ $kelasStatus }}">{{ $statusKolom }}</span></div>
      <p class="tk-ref-meta">{{ $ketKolom }}</p>
      <ul class="tk-syarat">@foreach ($syaratKolom as [$teksSyarat, $okSyarat])<li class="{{ $okSyarat ? 'is-ok' : '' }}">{{ $teksSyarat }}</li>@endforeach</ul>
      @foreach ($daftarKolom as $bukti)
                @php $urlBerkas = $bukti->berkas_path ? route('tiket.bukti.berkas', [$tiket->id, $bukti->id, 'v' => $bukti->versi()]) : null; $milikSendiri = $belumTertangani && $bukti->diunggah_oleh === auth()->id(); @endphp
                <article class="tk-bukti-kartu">
                  @if ($urlBerkas && $bukti->jenis === 'video')
                    <div class="tk-bukti-media"><video controls preload="metadata" src="{{ $urlBerkas }}"></video></div>
                  @elseif ($urlBerkas && $bukti->jenis === 'dokumen')
                    <div class="tk-bukti-media tk-bukti-dok"><svg class="icon" width="18" height="18" aria-hidden="true"><use href="#ic-doc"/></svg><a href="{{ $urlBerkas }}" target="_blank" rel="noopener noreferrer">Buka PDF</a></div>
                  @elseif ($urlBerkas)
                    <div class="tk-bukti-media"><button type="button" class="tk-bukti-thumb" data-src="{{ $urlBerkas }}" aria-label="Perbesar foto bukti {{ $bukti->id }}"><img src="{{ $urlBerkas }}" alt="Bukti foto {{ $bukti->id }}" loading="lazy"></button></div>
                  @endif
                  <div class="tk-bukti-meta">
                    <span class="tk-bukti-tahap {{ $bukti->tahap === 'penyelesaian' ? 'is-akhir' : 'is-awal' }}">{{ $bukti->tahap === 'penyelesaian' ? 'Akhir' : 'Awal' }}</span>
                    @if ($bukti->tindakan)<span class="tk-bukti-tindakan">{{ config('ews.jenis_tindakan')[$bukti->tindakan] ?? $bukti->tindakan }}</span>@endif
                    <span class="tk-ref-meta">{{ \App\Support\Zona::waktu($bukti->waktu, 'd M Y, H.i') }}</span>
                    @php $bisaGanti = $belumTertangani && $bukti->berkas_path && $bukti->jenis !== 'video'; $bisaHapus = $bolehBukti && $bukti->berkas_path; @endphp
                    {{-- Foto bisa diganti semua peran selama respon belum ditutup; tautan hanya oleh pengunggahnya. --}}
                    @if ($bisaGanti || $bisaHapus || ($milikSendiri && $bukti->daftarTautan() !== []))
                      <details class="tk-bukti-menu"><summary aria-label="Aksi bukti">⋯</summary>
                        <div class="tk-bukti-menu-isi">
                          @if ($bisaGanti)
                            <form method="post" action="{{ route('tiket.bukti.ganti', [$tiket->id, $bukti->id]) }}" enctype="multipart/form-data" class="tk-ref-form">@csrf
                              <b>Ganti foto</b>
                              <label for="ganti-{{ $bukti->id }}">Foto pengganti (JPG, PNG, atau PDF, maks. 4 MB)</label>
                              <input id="ganti-{{ $bukti->id }}" type="file" name="berkas" accept="image/jpeg,image/png,application/pdf" required>
                              <button type="submit">Simpan foto</button>
                            </form>
                          @endif
                          @if ($bisaHapus)
                            <button type="button" class="tk-bukti-hapus" data-hapus-bukti="{{ route('tiket.bukti.hapus', [$tiket->id, $bukti->id]) }}" data-tahap-hapus="{{ $bukti->tahap === 'penyelesaian' ? 'penyelesaian' : 'respons awal' }}">Hapus foto</button>
                          @endif
                          @foreach ($milikSendiri ? $bukti->daftarTautan() : [] as $tautan)
                            <form method="post" action="{{ route('tiket.bukti.tautan', [$tiket->id, $bukti->id]) }}" class="tk-ref-form">@csrf
                              <b>Perbaiki tautan</b>
                              <label for="tautan-{{ $bukti->id }}">Tautan yang benar</label>
                              <input id="tautan-{{ $bukti->id }}" type="url" name="tautan" value="{{ $tautan }}" required maxlength="2048">
                              <button type="submit">Simpan tautan</button>
                            </form>
                          @endforeach
                        </div>
                      </details>
                    @endif
                  </div>
                  <p class="tk-ref-meta tk-bukti-oleh">@if ($bukti->disposisi)Lewat link · {{ $bukti->disposisi->penerima() }}{{ $bukti->nama_pengunggah ? ' · '.$bukti->nama_pengunggah.' ('.$bukti->nrp_pengunggah.')' : '' }}@elseif ($bukti->pengunggah)Diunggah oleh {{ $bukti->pengunggah->nama }}@endif</p>
                  @if ($bukti->komentar)<p class="tk-bukti-komentar" title="{{ $bukti->komentar }}">“{{ $bukti->komentar }}”</p>@endif
                  @foreach ($bukti->daftarTautan() as $tautan)
                    @php $namaPlatform = \App\Models\TiketBukti::labelTautan($tautan); $ikon = $ikonPlatform[$namaPlatform] ?? null; @endphp
                    <div class="tk-bukti-tautan">
                      @if ($ikon)<img src="/assets/img/platforms/{{ $ikon }}.svg" alt="" width="28" height="28">@else<span class="tk-bukti-inisial" aria-hidden="true">{{ strtoupper(mb_substr($namaPlatform, 0, 1)) }}</span>@endif
                      <span class="tk-bukti-tautan-nama"><b>{{ $namaPlatform }}</b><small>{{ preg_replace('/^www\./i', '', (string) parse_url($tautan, PHP_URL_HOST)) }}</small></span>
                      <a class="fd-btn fd-btn-outline" href="{{ $tautan }}" target="_blank" rel="noopener noreferrer">Buka</a>
                    </div>
                  @endforeach
                </article>
      @endforeach
      @if ($bolehBukti)
        <div class="tk-tahap-aksi">
          @if ($tahapKolom === 'respons')
            <button type="button" class="fd-btn {{ $adaRespons ? 'fd-btn-outline' : 'fd-btn-primary' }}" data-buka-unggah="respons">{{ $adaRespons ? 'Tambah respons awal' : 'Unggah respons awal' }}</button>
          @elseif ($bolehPenyelesaian)
            <button type="button" class="fd-btn {{ $buktiAkhir->isEmpty() ? 'fd-btn-primary' : 'fd-btn-outline' }}" data-buka-unggah="penyelesaian">{{ $buktiAkhir->isEmpty() ? 'Unggah bukti penyelesaian' : 'Tambah bukti penyelesaian' }}</button>
          @else
            <button type="button" class="fd-btn fd-btn-outline" disabled>Unggah bukti penyelesaian</button>
            <p class="tk-ref-meta tk-kunci-ket">Terbuka setelah respons awal tersimpan.</p>
          @endif
        </div>
      @endif
    </section>
  @endforeach
</div>
@if ($bolehBukti)
  <dialog id="tk-unggah-dialog" class="tk-unggah-dialog" data-tahap="respons" data-berikut="{{ $bolehPenyelesaian ? 'penyelesaian' : 'respons' }}" data-buka="{{ old('tahap') ?? '' }}" aria-labelledby="tk-unggah-judul">
    <header class="tk-unggah-kepala">
      <h2 id="tk-unggah-judul"><span data-untuk="respons">Unggah respons awal</span><span data-untuk="penyelesaian">Unggah bukti penyelesaian</span></h2>
      <button type="button" class="fd-btn fd-btn-outline" data-tutup-unggah>Tutup</button>
    </header>
    {{-- Bukti pertama memindahkan tiket Terkirim ke Dalam penanganan; dikonfirmasi seperti tombol Mulai penanganan. --}}
    <form method="post" action="/tiket/{{ $tiket->id }}/bukti" enctype="multipart/form-data" class="tk-unggah-form"@if ($tiket->status === \App\Enums\StatusTiket::Terkirim) onsubmit="return confirm('Simpan bukti? Tiket {{ $tiket->nomor }} pindah ke Dalam penanganan.')"@endif>
      @csrf
      <input type="hidden" name="tahap" value="respons" data-input-tahap>
      <div class="tk-unggah-isi">
        <p class="tk-unggah-syarat">
          <span data-untuk="respons">Cukup satu: tautan balasan atau tangkapan layar, di salah satu postingan.</span>
          <span data-untuk="penyelesaian">Pilih jenis tindakan dan unggah minimal satu foto atau berkas di setiap postingan. Tautan rilis boleh kosong.</span>
          <small>Foto JPG/PNG atau PDF, maks. 4 MB per berkas. Foto diperkecil otomatis.</small>
        </p>
        <fieldset data-untuk="penyelesaian" data-matikan class="tk-tindakan">
          <legend>Jenis tindakan (wajib)</legend>
          <div class="tk-pil-baris">
            @foreach (config('ews.jenis_tindakan') as $kode => $nama)
              <label class="tk-pil"><input class="fd-sr" type="radio" name="tindakan" value="{{ $kode }}" required @checked(old('tindakan') === $kode)><span>{{ $nama }}</span></label>
            @endforeach
          </div>
          @error('tindakan')<small class="galat" role="alert">{{ $message }}</small>@enderror
        </fieldset>
        <div data-untuk="respons" class="tk-contoh">
          <span class="tk-contoh-judul">Contoh komentar balasan</span>
          <div class="tk-pil-baris">
            <button type="button" class="tk-contoh-pil" data-teks="Terima kasih atas pengaduannya, Kak. {{ $tiket->satuanTujuan->nama }} segera menindaklanjuti.">Pengaduan diterima</button>
            <button type="button" class="tk-contoh-pil" data-teks="Petugas {{ $tiket->satuanTujuan->nama }} sudah melaksanakan patroli di lokasi. Terima kasih, Kak.">Sudah ditindak</button>
            <button type="button" class="tk-contoh-pil" data-teks="Petugas {{ $tiket->satuanTujuan->nama }} sudah memeriksa di lapangan. Informasi tersebut tidak benar (hoaks).">Ternyata hoaks</button>
          </div>
        </div>
        <label for="bukti-komentar"><span data-untuk="respons">Komentar yang Anda kirim (boleh kosong)</span><span data-untuk="penyelesaian">Catatan tindakan (boleh kosong)</span></label>
        <textarea id="bukti-komentar" name="komentar" rows="3" maxlength="1000">{{ old('komentar') }}</textarea>
        @include('tiket.bukti-postingan', ['sumber' => $sumberBukti, 'ringkas' => true,
          'labelTautan' => '<span data-untuk="respons">Tautan balasan Anda (boleh kosong)</span><span data-untuk="penyelesaian">Tautan rilis (boleh kosong)</span>',
          'labelBerkas' => '<span data-untuk="respons">Tangkapan layar (boleh kosong)</span><span data-untuk="penyelesaian">Foto/berkas tindakan (wajib)</span>'])
      </div>
      <footer class="tk-unggah-kaki">
        <button type="button" class="fd-btn fd-btn-outline" data-tutup-unggah>Batal</button>
        <button type="submit" class="fd-btn fd-btn-primary">Simpan bukti</button>
      </footer>
    </form>
  </dialog>
@endif

@if ($bolehBukti)
  <dialog id="tk-hapus-dialog" class="tk-hapus-dialog" aria-labelledby="tk-hapus-judul">
    <form method="post" action="" class="tk-unggah-form">@csrf @method('DELETE')
      <header class="tk-unggah-kepala"><h2 id="tk-hapus-judul">Hapus foto ini?</h2></header>
      <div class="tk-unggah-isi">
        <p class="tk-hapus-teks">Foto bukti <b data-hapus-tahap>respons awal</b> akan dihapus dari tiket dan dari penyimpanan.<small>Tindakan ini tidak bisa dibatalkan.</small></p>
      </div>
      <footer class="tk-unggah-kaki">
        <button type="button" class="fd-btn fd-btn-outline" data-tutup-hapus>Batal</button>
        <button type="submit" class="fd-btn fd-btn-bahaya">Hapus foto</button>
      </footer>
    </form>
  </dialog>
@endif
<dialog id="tk-bukti-lightbox" class="tk-bukti-lightbox" aria-label="Foto bukti"><img alt="Foto bukti diperbesar"><button type="button" class="fd-btn fd-btn-outline" data-tutup>Tutup</button></dialog>
<script>
(() => {
  const dlg = document.getElementById('tk-bukti-lightbox');
  if (!dlg) return;
  document.querySelectorAll('.tk-bukti-thumb').forEach((b) => b.addEventListener('click', () => {
    if (typeof dlg.showModal !== 'function') { window.open(b.dataset.src, '_blank', 'noopener'); return; }
    dlg.querySelector('img').src = b.dataset.src; dlg.showModal();
  }));
  dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.hasAttribute('data-tutup')) dlg.close(); });
})();
</script>
