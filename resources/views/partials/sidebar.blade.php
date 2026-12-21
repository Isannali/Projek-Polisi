@php
  $penggunaAktif = auth()->user();
  $jumlahSidebar = \App\Support\Menu::jumlah($penggunaAktif);
  // Akun Polda dan jajarannya memakai logo Polda sebagai foto; Mabes dan Polda tanpa berkas logo tetap inisial.
  $logoAkun = $penggunaAktif?->penugasanPeran->map(fn ($p) => $p->cakupan?->logo())->filter()->first();
@endphp
@once
  <script src="/assets/js/icons.js?v={{ filemtime(public_path('assets/js/icons.js')) }}"></script>
@endonce
{{-- Akun tanpa penugasan tingkat Mabes memakai sidebar coklat Polri. --}}
<aside id="mobile-navigation" class="app-sidebar{{ auth()->check() && ! auth()->user()->penugasanPeran->contains(fn ($p) => $p->cakupan?->jenis === 'mabes') ? ' tingkat-polda' : '' }}">
  <a href="/ringkasan" class="brand">
    <span class="brand-mark"><img src="/assets/img/polisi-mark.svg" alt="" aria-hidden="true"></span>
    <div class="brand-word">Polisi</div>
    <div>
      <div class="brand-tagline">Ruang kerja petugas</div>
      <div class="brand-moto">Aduan · Tiket · Tindak lanjut</div>
    </div>
  </a>

  <div class="side-cari" role="search">
    <svg class="icon" aria-hidden="true"><use href="#ic-search"/></svg>
    <input type="search" id="side-cari" placeholder="Cari menu" aria-label="Cari menu" autocomplete="off">
  </div>

  <div class="sidebar-nav-scroll">
    @foreach (\App\Support\Menu::untuk($penggunaAktif) as $grupMenu)
      <div class="side-section">
        <div class="side-label">{{ $grupMenu['judul'] }}</div>
        <nav class="side-nav" aria-label="{{ $grupMenu['judul'] }}">
          @foreach ($grupMenu['item'] as $itemMenu)
            @php $lencana = \App\Support\Menu::lencana($itemMenu, $jumlahSidebar); @endphp
            <a href="{{ $itemMenu['url'] }}" class="side-link{{ \App\Support\Menu::aktif($itemMenu) ? ' active' : '' }}" @if (\App\Support\Menu::aktif($itemMenu)) aria-current="page" @endif><svg class="icon" aria-hidden="true"><use href="#{{ $itemMenu['ikon'] }}"/></svg>{{ $itemMenu['label'] }}@if ($lencana['hitung'] && ($jumlahSidebar[$lencana['hitung']] ?? 0)) @php $n = $jumlahSidebar[$lencana['hitung']]; $ket = $n.' '.\App\Support\Menu::keteranganHitung($lencana['hitung']).($lencana['url'] !== $itemMenu['url'] ? ', lihat tab '.$lencana['label'] : ''); @endphp<span class="count{{ $lencana['merah'] ? ' red' : '' }}" title="{{ $ket }}" aria-label="{{ $ket }}" role="img">{{ $n > 99 ? '99+' : $n }}</span>@endif</a>
          @endforeach
        </nav>
      </div>
    @endforeach
    <p class="side-kosong" id="side-kosong" role="status" hidden>Menu tidak ditemukan.</p>
  </div>

  <div class="sidebar-lower">
    <div class="sidebar-foot">
      @include('partials.pengambilan-jam')
      <a href="/pengaturan" class="user-chip" aria-label="Akun dan pengaturan">
        <div class="user-avatar{{ $logoAkun ? ' is-logo' : '' }}">@if ($logoAkun)<img src="{{ $logoAkun }}" alt="" width="36" height="36">@else{{ strtoupper(mb_substr($penggunaAktif->nama, 0, 2)) }}@endif</div>
        <div>
          <div class="name">{{ $penggunaAktif->nama }}</div>
          <div class="role">{{ $penggunaAktif->perananAktif()->first()?->nama }}</div>
        </div>
      </a>
      @if ($penggunaAktif->penugasanAktif()->count() > 1)<a href="/peran" class="side-link" style="margin-top:8px">Ganti peran</a>@endif
      <form method="post" action="/keluar">
        @csrf
        <button type="submit" class="side-link" style="margin-top:8px"><svg class="icon" aria-hidden="true"><use href="#ic-logout"/></svg>Keluar</button>
      </form>
    </div>
  </div>
</aside>
<script>
(() => {
  const aside = document.getElementById('mobile-navigation');
  const nav = aside ? aside.querySelector('.sidebar-nav-scroll') : null;
  if (!aside || !nav) return;

  const keyNav = 'senlert.sidebar.navScroll';
  const keyAside = 'senlert.sidebar.asideScroll';
  try {
    const savedNav = sessionStorage.getItem(keyNav);
    if (savedNav !== null) nav.scrollTop = parseInt(savedNav, 10) || 0;
    const savedAside = sessionStorage.getItem(keyAside);
    if (savedAside !== null) aside.scrollTop = parseInt(savedAside, 10) || 0;
  } catch (_) {}

  const save = () => {
    try {
      sessionStorage.setItem(keyNav, String(nav.scrollTop));
      sessionStorage.setItem(keyAside, String(aside.scrollTop));
    } catch (_) {}
  };

  // Cari menu: sembunyikan tautan yang tidak cocok beserta judul grupnya.
  const cari = document.getElementById('side-cari');
  const kosong = document.getElementById('side-kosong');
  const saring = () => {
    const kata = cari.value.trim().toLocaleLowerCase();
    let ada = 0;
    nav.querySelectorAll('.side-section').forEach((g) => {
      let cocok = 0;
      g.querySelectorAll('.side-link').forEach((a) => {
        const lolos = !kata || a.textContent.toLocaleLowerCase().includes(kata);
        a.hidden = !lolos;
        if (lolos) cocok++;
      });
      g.hidden = !cocok;
      ada += cocok;
    });
    kosong.hidden = ada > 0;
  };
  if (cari && kosong) {
    cari.addEventListener('input', saring);
    cari.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { cari.value = ''; saring(); }
      else if (e.key === 'Enter') { e.preventDefault(); nav.querySelector('.side-link:not([hidden])')?.click(); }
    });
  }

  // Tepi bawah memudar hanya selama masih ada menu di bawahnya (layar pendek), supaya menu terakhir tidak tampak hilang di balik blok akun.
  const pudar = () => nav.classList.toggle('ada-bawah', nav.scrollTop + nav.clientHeight < nav.scrollHeight - 2);
  nav.addEventListener('scroll', pudar, { passive: true });
  addEventListener('resize', pudar, { passive: true });
  if (window.ResizeObserver) new ResizeObserver(pudar).observe(nav);
  if (cari) cari.addEventListener('input', pudar);
  pudar();

  nav.addEventListener('scroll', save, { passive: true });
  aside.addEventListener('scroll', save, { passive: true });
  aside.querySelectorAll('.side-link, .brand, .user-chip').forEach((link) => {
    link.addEventListener('click', save);
  });
})();
</script>
