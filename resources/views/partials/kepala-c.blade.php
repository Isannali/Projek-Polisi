{{-- Kepala gaya C: H1 + lonceng (panel notifikasi ikut di sini). Halaman layouts.app: @section('gaya-c', '1'), opsional @section('kembali', '/tiket') bila induk halaman detail tidak bisa ditebak dari menu (Menu::kembali); CSS halaman lewat @push('kepala-akhir'). Halaman mandiri: @include('partials.kepala-c', ['judul' => '…', 'kembali' => null]) + gaya-c.css. --}}
@php
  $judul = $judul ?? $__env->yieldContent('judul');
  // Kembali = halaman induk (tiket -> daftar Tiket), bukan halaman sebelumnya (permintaan 16 Des 2026). Lihat Menu::kembali().
  $kembali = \App\Support\Menu::kembali($kembali ?? null);
  // Sub judul: @section('petunjuk') halaman, atau petunjuk menu (app/Support/Menu.php) di halaman utama menu.
  $petunjuk = ($petunjuk ?? null) ?: \App\Support\Menu::petunjuk();
  $pengguna = auth()->user();
  $belumDibaca = $pengguna->unreadNotifications()->count();
  $terbaruId = $belumDibaca > 0 ? $pengguna->unreadNotifications()->latest()->value('id') : '';
@endphp
{{-- Hanya tampil di tablet: di HP tombol Menu sudah ada di bilah bawah, dan logo cukup di laci menu. --}}
<div class="fd-mobilebar">
  <button class="topbar-menu" type="button" aria-label="Buka menu" aria-controls="mobile-navigation" aria-expanded="false"><svg class="icon" aria-hidden="true"><use href="#ic-menu"/></svg><span>Menu</span></button>
</div>
<header class="fd-head">
  @if ($kembali)
    <div class="fd-kembali-baris">
      <a href="{{ $kembali }}" class="fd-kembali">← Kembali</a>
      <span class="fd-remah">{{ \App\Support\Menu::bagian() }} / {{ $judul }}</span>
    </div>
  @endif
  <h1>{{ $judul }}</h1>
  @if ($petunjuk)<p class="fd-subjudul">{{ $petunjuk }}</p>@endif
  <div class="fd-head-aksi">
    {{-- Opsional: halaman mengisi @section('aksi-kepala') (dipakai Ringkasan untuk filter periode); halaman lain tidak berubah. --}}
    @yield('aksi-kepala')
    <a href="{{ route('notifikasi.index') }}" class="fd-bell" aria-label="{{ $belumDibaca ? 'Notifikasi, '.$belumDibaca.' belum dibaca' : 'Notifikasi' }}" aria-haspopup="dialog" aria-controls="panel-notifikasi" data-notifikasi-bell data-notifikasi-latest="{{ $terbaruId }}">
      <svg class="icon" aria-hidden="true"><use href="#ic-bell"/></svg>
      <span data-notifikasi-count @if (! $belumDibaca) hidden @endif>{{ $belumDibaca > 99 ? '99+' : $belumDibaca }}</span>
    </a>
  </div>
</header>
@include('partials.panel-notifikasi')
