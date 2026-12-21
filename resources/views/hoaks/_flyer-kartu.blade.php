{{-- Kartu ringkas e-flyer (halaman tiket dan /hoaks): status, cuplikan poster, tombol yang membuka dialog editor. --}}
@php $tersimpan = $klarifikasi->exists; @endphp
<section class="hk-ringkas {{ $kelas ?? '' }}" id="{{ $id ?? 'hk-ringkas' }}" aria-labelledby="{{ $id ?? 'hk-ringkas' }}-judul">
  <div class="hk-ringkas-kepala">
    <h3 id="{{ $id ?? 'hk-ringkas' }}-judul">E-flyer klarifikasi</h3>
    <span class="hk-pil {{ $tersimpan ? 'is-ada' : 'is-opsional' }}">{{ $tersimpan ? 'Tersimpan' : 'Opsional' }}</span>
  </div>
  <div class="hk-ringkas-isi">
    @if ($tersimpan)
      <button type="button" class="hk-ringkas-cuplik" data-flyer-buka aria-label="Buka e-flyer">
        <img src="/hoaks/{{ $tiket->id }}/flyer.png?v={{ $klarifikasi->updated_at?->timestamp }}" width="1080" height="1350" alt="" loading="lazy">
      </button>
      <div class="hk-ringkas-teks">
        <p class="hk-ringkas-judul">{{ $klarifikasi->judul }}</p>
        <p class="hk-ringkas-meta">Disimpan {{ \App\Support\Zona::waktu($klarifikasi->updated_at, 'd M, H.i') }}</p>
        <div class="hk-ringkas-aksi">
          <button type="button" class="fd-btn fd-btn-primary" data-flyer-buka>Ubah e-flyer</button>
          <a class="fd-btn-outline" href="/hoaks/{{ $tiket->id }}/flyer.png" download="klarifikasi-{{ $tiket->nomor }}.png">Unduh PNG</a>
          @if ($keHoaks ?? false)<a class="fd-btn-outline" href="/hoaks/{{ $tiket->id }}">Catat publikasi</a>@endif
        </div>
      </div>
    @else
      <div class="hk-ringkas-teks">
        <p class="hk-ringkas-meta">Bila perlu, buat poster klarifikasi untuk diunggah Humas ke media sosial. Tidak wajib untuk menutup tiket.</p>
        <div class="hk-ringkas-aksi">
          <button type="button" class="fd-btn-outline" data-flyer-buka>Buat e-flyer</button>
        </div>
      </div>
    @endif
  </div>
</section>
