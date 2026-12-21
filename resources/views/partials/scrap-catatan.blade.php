{{-- Catatan status Ambil data sekarang, hanya saat tidak tersedia (menunggu/berjalan tampil di scrap-status); hanya untuk pemegang hak Scrap Now (Super Admin). --}}
@if (! empty($scrapNow) && auth()->user()->punyaHak(\App\Enums\Hak::PengambilanManual) && ! $scrapNow['aktif'])
  <p class="{{ $kelas ?? 'ov-note' }}">
    @if (auth()->user()->punyaHak(\App\Enums\Hak::AdminKonfigurasi))
      Ambil data sekarang tidak tersedia: sumber pengambilan data belum diatur. Hubungi tim pengelola.
    @else
      Ambil data sekarang sedang tidak tersedia. Hubungi admin.
    @endif
  </p>
@endif
