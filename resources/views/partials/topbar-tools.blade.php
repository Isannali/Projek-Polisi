@php($notifikasiBelumDibaca = auth()->user()->unreadNotifications()->count())
@php($notifikasiTerbaruId = $notifikasiBelumDibaca > 0 ? auth()->user()->unreadNotifications()->latest()->value('id') : '')
<div class="topbar-tools">
  <button class="topbar-menu" type="button" aria-label="Buka menu" aria-controls="mobile-navigation" aria-expanded="false"><svg class="icon" aria-hidden="true"><use href="#ic-menu"/></svg><span>Menu</span></button>
  <a href="/ringkasan" class="mobile-brand" hidden>
    <img src="/assets/img/logo-polri.png" alt="Lambang Polri" width="32" height="30">
    <img src="/assets/img/logo-emblem.png?v={{ filemtime(public_path('assets/img/logo-emblem.png')) }}" alt="" width="32" height="32">
    <strong>SAS</strong>
  </a>
    <form method="get" action="{{ route('cari') }}" class="topbar-search" role="search">
      <svg class="icon" aria-hidden="true"><use href="#ic-search"/></svg>
      <input type="search" name="q" value="{{ request()->routeIs('cari') ? $q : '' }}" maxlength="120" placeholder="Cari tiket, data, atau wilayah…" aria-label="Cari di SAS" required>
      <button type="submit" class="topbar-submit">Cari</button>
    </form>
  <div class="topbar-actions">
    @isset($dataPer)
      <?php $segar = \App\Support\Kesegaran::dari($dataPer); ?>
      <span class="topbar-pulse"><i class="ov-umur-{{ $segar['kelas'] }}" aria-hidden="true"></i>Data per {{ \App\Support\Zona::waktu($dataPer, 'H.i') }} ({{ $segar['umur'] }})</span>
    @endisset
    <time class="date-chip" datetime="{{ now(\App\Support\Zona::nama())->toIso8601String() }}">{{ now(\App\Support\Zona::nama())->locale('id')->translatedFormat('D, d M Y · H.i') }} {{ \App\Support\Zona::label() }}</time>
    <a href="/pengaturan" class="topbar-icon" aria-label="Pengaturan"><svg class="icon" aria-hidden="true"><use href="#ic-settings"/></svg></a>
    <a href="{{ route('notifikasi.index') }}" class="topbar-icon topbar-notifications" aria-label="{{ $notifikasiBelumDibaca ? 'Notifikasi, '.$notifikasiBelumDibaca.' belum dibaca' : 'Notifikasi' }}" aria-haspopup="dialog" aria-controls="panel-notifikasi" data-notifikasi-bell data-notifikasi-latest="{{ $notifikasiTerbaruId }}">
      <svg class="icon" aria-hidden="true"><use href="#ic-bell"/></svg>
      <span data-notifikasi-count @if (! $notifikasiBelumDibaca) hidden @endif>{{ $notifikasiBelumDibaca > 99 ? '99+' : $notifikasiBelumDibaca }}</span>
    </a>
    <img class="topbar-polri-logo" src="/assets/img/logo-polri.png" alt="Lambang Polri" width="40" height="40">
    <a href="/pengaturan" class="topbar-identity"><strong>{{ auth()->user()->nama }}</strong><span>{{ auth()->user()->perananAktif()->first()?->nama }}</span></a>
  </div>
</div>
@include('partials.panel-notifikasi')
