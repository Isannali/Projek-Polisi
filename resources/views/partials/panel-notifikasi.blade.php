{{-- Panel notifikasi; dibuka oleh lonceng di topbar-tools atau kepala-c. --}}
<dialog id="panel-notifikasi" class="notification-drawer" aria-labelledby="panel-notifikasi-judul" data-url="{{ route('notifikasi.panel') }}">
  <header>
    <h2 id="panel-notifikasi-judul">Notifikasi</h2>
    {{-- Tombol "Tandai semua dibaca" dari isi panel dipindah ke sini oleh notifikasi-badge.js, supaya sebaris dengan judul. --}}
    <span data-notifikasi-slot-semua style="margin-right:auto"></span>
    <div style="display:flex;gap:6px;align-items:center;">
      <button type="button" class="notification-tes" data-notifikasi-sound-test title="Putar contoh suara notifikasi">Tes suara</button>
      <form method="dialog"><button type="submit" aria-label="Tutup notifikasi" autofocus><svg class="notification-x" viewBox="0 0 14 14" width="14" height="14" aria-hidden="true"><path d="M2 2l10 10M12 2L2 12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button></form>
    </div>
  </header>
  @if (config('services.webpush.public'))
    <div data-notifikasi-push-baris hidden>
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 20px;border-bottom:1px solid #e3e8f0;font-size:13px;color:#526077">
        <span>Notifikasi tetap muncul walau tab SAS tidak sedang dibuka atau sudah ditutup.</span>
        <button type="button" class="btn btn-ghost btn-sm" style="flex:none" data-notifikasi-push data-kunci="{{ config('services.webpush.public') }}" data-token="{{ csrf_token() }}" data-pengguna="{{ auth()->id() }}" aria-pressed="false">Aktifkan notif perangkat</button>
      </div>
    </div>
  @endif
  <div class="notification-drawer-body" data-notifikasi-panel></div>
  <p class="notification-drawer-status" role="status" data-notifikasi-status></p>
  <footer><a href="{{ route('notifikasi.index') }}">Lihat semua notifikasi →</a></footer>
</dialog>
