@if ($belumDibaca > 0)
  <form method="post" action="{{ route('notifikasi.baca-semua') }}" class="notification-mark-all">
    @csrf <button type="submit">Tandai semua dibaca</button>
  </form>
@endif
<ul class="notification-items" aria-label="Notifikasi terbaru">
  @forelse ($daftar as $item)
    <li @class(['notification-unread' => ! $item->read_at])>
      <strong>{{ $item->data['judul'] ?? 'Pembaruan sistem' }}</strong>
      <p>{{ $item->data['pesan'] ?? 'Ada pembaruan pada akun Anda.' }}</p>
      <small>{{ $item->created_at?->timezone(\App\Support\Zona::nama())->locale('id')->translatedFormat('D, d M · H.i') }} {{ \App\Support\Zona::label() }} · {{ $item->read_at ? 'Dibaca' : 'Belum dibaca' }}</small>
      @if ($item->tautan_aman || ! $item->read_at)
        <div class="notification-item-actions">
          @if ($item->tautan_aman)<a href="{{ $item->tautan_aman }}">Buka halaman terkait →</a>@endif
          @if (! $item->read_at)
            <form method="post" action="{{ route('notifikasi.baca', $item->id) }}">
              @csrf <button type="submit">Tandai dibaca</button>
            </form>
          @endif
        </div>
      @endif
    </li>
  @empty
    <li>Belum ada notifikasi untuk akun ini.</li>
  @endforelse
</ul>
