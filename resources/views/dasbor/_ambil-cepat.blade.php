{{-- Ambil data sekarang (ambil cepat), hanya Super Admin dan Owner, di halaman /ambil-data. $bagian: 'setup' di panel atas, 'hasil' di bawahnya.
     Perilaku: assets/js/ambil-cepat.js. --}}
@if ($bagian === 'setup')
<form id="abk-setup" method="post" action="{{ route('ambil-cepat.mulai') }}" data-putaran-url="{{ route('pengaturan.scrap-now') }}" aria-labelledby="abk-jdl">
  @csrf
  <div>
    <h2 id="abk-jdl">Ambil data sekarang</h2>
    <p class="abk-sub">Pilih cara ambil data. Postingan yang masuk langsung dinilai level sentimennya dan tampil di Topik.</p>
  </div>
  @php($bisaPutaran = auth()->user()->punyaHak(\App\Enums\Hak::PengambilanManual))
  {{-- General: semua kata kunci aktif. Specific: satu frasa yang diketik. Keduanya memakai pilihan cara di bawah (sekali atau 5/10/15 menit).
       Pilihan ini hanya untuk Super Admin dan Owner; akun berizin per akun hanya mendapat General. --}}
  @if (auth()->user()->punyaPeran(\App\Enums\PeranKode::SuperAdmin))
  @php($wilayahAmbil = app(\App\Services\Konfigurasi\ParameterService::class)->wilayahPengambilan())
  <fieldset class="abk-f"><legend>Yang diambil</legend>
    <div class="abk-seg">
      <label><input type="radio" name="jenis" value="general" checked><span>General</span></label>
      <label><input type="radio" name="jenis" value="specific"><span>Spesific</span></label>
      <label><input type="radio" name="jenis" value="tautan"><span>Tautan</span></label>
    </div>
    <p class="abk-ket-jenis" id="abk-ket-umum">Semua kata kunci aktif, seperti pengambilan selama ini.</p>
    <div class="abk-khusus" id="abk-khusus" hidden>
      <label for="abk-kata">Konten yang dicari</label>
      <input type="text" id="abk-kata" name="kata" required minlength="3" maxlength="80" autocomplete="off" placeholder="Contoh: begal motor" aria-describedby="abk-ket-khusus" disabled>
      <p class="abk-ket-jenis" id="abk-ket-khusus">Hanya frasa ini yang dicari di semua sumber aktif, sekali atau terus selama waktu yang dipilih, untuk postingan {{ (int) config('ews.sumber.rutin_lookback_jam', 36) }} jam terakhir. Memakai kuota kredit di luar jam.@if ($wilayahAmbil) Yang disimpan hanya postingan di wilayah pengambilan: {{ implode(', ', $wilayahAmbil) }}.@endif</p>
    </div>
    {{-- Tautan: postingan yang tautannya sudah diketahui (mis. dari laporan) dibaca langsung, tanpa pencarian kata. Selalu sekali ambil. --}}
    <div class="abk-khusus" id="abk-tautan" hidden>
      <label for="abk-tautan-isi">Tautan postingan</label>
      <textarea id="abk-tautan-isi" name="tautan" rows="3" required maxlength="5200" autocomplete="off" placeholder="https://www.threads.com/@akun/post/..." aria-describedby="abk-ket-tautan" disabled></textarea>
      <p class="abk-ket-jenis" id="abk-ket-tautan">Satu tautan per baris, paling banyak {{ \App\Http\Controllers\Web\MenuController::TAUTAN_MAKS }}. Bisa TikTok, Instagram, Facebook, YouTube, X, dan Threads. Postingan dibaca langsung lalu dinilai seperti data lain, paling lama 30 hari ke belakang. Memakai kuota kredit di luar jam.@if ($wilayahAmbil) Yang disimpan hanya postingan di wilayah pengambilan: {{ implode(', ', $wilayahAmbil) }}.@endif</p>
    </div>
  </fieldset>
  @endif
  <fieldset class="abk-f" id="abk-cara"><legend>Cara ambil data</legend>
    @if ($bisaPutaran)
    <label class="abk-opsi"><input type="radio" name="menit" value="putaran" checked><span><b>Sekali ambil (satu putaran)</b><small>Semua sumber diambil satu kali, sama seperti jadwal otomatis. Kemajuan dan hasilnya tampil di kotak Hasil ambil data.</small></span></label>
    @endif
    <div class="abk-opsi"><b>Ambil terus selama</b><small>Diulang sampai waktu habis lalu berhenti sendiri. Hasilnya tampil di kotak Hasil ambil data, tanpa notifikasi ke Polda.</small>
      <div class="abk-seg">
        @foreach (\App\Services\Ingesti\AmbilCepat::MENIT as $m)<label><input type="radio" name="menit" value="{{ $m }}" @checked(! $bisaPutaran && $loop->first)><span>{{ $m }} menit</span></label>@endforeach
      </div>
    </div>
  </fieldset>
  @php($sisaManual = app(\App\Services\Ingesti\PenarikanSegera::class)->sisaHariIni())
  <p class="abk-ket-jenis">Sisa ambil manual hari ini: {{ $sisaManual }} dari {{ (int) config('ews.scrap_manual_per_hari') }} (sekali ambil dan 5/10/15 menit dihitung bersama; jadwal per jam tidak).</p>
  <p class="abk-galat" id="abk-galat" role="alert" hidden></p>
  <div class="abk-aksi">
    <button type="submit" class="fd-btn fd-btn-primary" id="abk-mulai">Mulai ambil data</button>
  </div>
  <button type="button" class="abk-polos abk-terakhir" id="abk-terakhir" hidden></button>
  @php($terakhirData = app(\App\Services\Ingesti\StatusPengambilan::class)->dataTerakhir())
  <details class="abk-jadwal"><summary>Jadwal otomatis per jam</summary><p>Pengambilan otomatis berjalan tiap jam tanpa perlu ditekan. {{ ($jedaCepat = app(\App\Services\Ingesti\KendaliPengambilan::class)->dijedaSampai()) ? 'Sedang dijeda sampai '.\App\Support\Zona::waktu($jedaCepat, 'j M, H.i') : 'Otomatis berikutnya '.\App\Support\Zona::waktu(app(\App\Services\Ingesti\JadwalApify::class)->slotBerikutnya(), 'H.i') }}.{{ $terakhirData ? ' Data terakhir masuk '.\App\Support\Zona::waktu($terakhirData, 'j M, H.i').'.' : ' Belum ada data masuk.' }}</p></details>
</form>
@else
<span class="fd-sr" id="abk-umum" role="status"></span>
<section id="abk-hasil" class="fd-card" aria-labelledby="abk-h" hidden
  data-status-url="{{ route('ambil-cepat.status') }}" data-berhenti-url="{{ route('ambil-cepat.berhenti') }}"
  data-zona="{{ \App\Support\Zona::nama() }}" data-zona-label="{{ \App\Support\Zona::label() }}">
  <div class="abk-kepala">
    <div class="abk-judul">
      <span class="abk-pil" id="abk-pil"></span>
      <h2 id="abk-h">Hasil ambil data</h2>
      <p class="abk-ket" id="abk-ket"></p>
    </div>
    <div class="abk-btns">
      <button type="button" class="fd-btn-outline" id="abk-henti" hidden>Berhenti</button>
      <button type="button" class="fd-btn fd-btn-primary" id="abk-muat" hidden>Buka Topik</button>
      <button type="button" class="fd-btn-outline" id="abk-lagi" hidden>Mulai lagi</button>
      <button type="button" class="abk-polos" id="abk-tutup" hidden>Tutup</button>
      <button type="button" class="fd-btn-outline abk-ikon" id="abk-lipat" aria-expanded="true" aria-controls="abk-isi" aria-label="Ciutkan hasil"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 15 6-6 6 6"/></svg></button>
    </div>
  </div>
  <p class="abk-pesan" id="abk-pesan" role="alert" hidden></p>
  <div class="abk-isi" id="abk-isi">
    <div class="abk-isi" id="abk-progres">
      <p class="abk-prog" id="abk-sisa"></p>
      <div class="abk-bar" id="abk-bar" role="progressbar" aria-label="Waktu ambil data yang sudah lewat" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i></i></div>
    </div>
    <p class="abk-kosong" id="abk-kosong" hidden><span class="abk-spin" id="abk-spin" aria-hidden="true"></span><span id="abk-kosong-teks"></span></p>
    <div class="abk-isi" id="abk-data" hidden>
      <p class="abk-rangkum" id="abk-rangkum" hidden></p>
      <div class="abk-ringkas"><span><b id="abk-n">0</b> postingan masuk</span><span class="abk-chips" id="abk-chips"></span></div>
      <div class="abk-chips" id="abk-level" role="group" aria-label="Saring menurut level"></div>
      <div class="abk-daftar-baris">
        <p class="abk-daftar-ket" id="abk-daftar-ket"></p>
        <div class="abk-chips abk-urut" id="abk-urut" role="group" aria-label="Urutan postingan">
          <button type="button" class="abk-chip" data-urut="terbaru" aria-pressed="true">Terbaru</button>
          <button type="button" class="abk-chip" data-urut="terlama" aria-pressed="false">Terlama</button>
        </div>
      </div>
      <ul id="abk-daftar" aria-label="Postingan terbaru"></ul>
    </div>
    <p class="abk-cat" id="abk-cat">Data ini juga masuk ke Topik dengan label Ambil cepat, tanpa notifikasi ke Polda.</p>
  </div>
</section>
@endif
