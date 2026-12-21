@php
  $fungsi = (string) $fungsi;
  // Tanpa gambar, logo platform asal postingan lebih terbaca daripada ikon fungsi; ikon fungsi hanya untuk respon tanpa postingan.
  $berkasLogo = ['facebook_group' => 'facebook', 'media_online' => 'newspaper'][$platform ?? ''] ?? ($platform ?? null);
  $logoPlatform = $berkasLogo && is_file(public_path("assets/img/platforms/{$berkasLogo}.svg")) ? "/assets/img/platforms/{$berkasLogo}.svg" : null;
@endphp
@if (! empty($gambar))
{{-- Gambar postingan lebih informatif daripada ikon kategori. Tautan CDN platform bisa kedaluwarsa, jadi ikon tetap disiapkan sebagai cadangan. --}}
<img src="{{ $gambar }}" alt="" width="48" height="48" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.display='none';this.nextElementSibling.removeAttribute('hidden')" style="display:block;width:48px;height:48px;object-fit:cover;border-radius:12px">
@endif
@if ($logoPlatform)
<span @if (! empty($gambar)) hidden @endif style="display:grid;place-items:center;width:100%;height:100%;min-width:44px;min-height:44px;border-radius:12px;background:#F1F5F9"><img src="{{ $logoPlatform }}" alt="" width="26" height="26" style="width:26px !important;height:26px !important"></span>
@else
<svg viewBox="0 0 64 64" width="48" height="48" focusable="false" @if (! empty($gambar)) hidden @endif>
  @if ($fungsi === 'ditlantas')
    <rect width="64" height="64" rx="12" fill="#2563eb"/><path d="M0 43 64 36v28H0Z" fill="#1e293b"/><path d="m0 52 64-7" stroke="#fcd34d" stroke-width="2" stroke-dasharray="6 5"/><path d="M7 33h14v8H7zm36-5h14v8H43z" fill="#fff"/><path d="M24 64 32 37l8 27" fill="#334155"/><path d="m31 50 1-5m-2 13 1-4" stroke="#f8fafc" stroke-width="2"/>
  @elseif ($fungsi === 'itwasda_propam')
    <rect width="64" height="64" rx="12" fill="#c2410c"/><path d="M17 13h24l8 8v30H17z" fill="#fff"/><path d="M41 13v9h8M23 30h19M23 36h19M23 42h12" fill="none" stroke="#9a3412" stroke-width="3" stroke-linecap="round"/><circle cx="47" cy="47" r="10" fill="#fcd34d"/><path d="m43 47 3 3 5-6" fill="none" stroke="#7c2d12" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
  @elseif (in_array($fungsi, ['intelkam', 'ditsamapta'], true))
    <rect width="64" height="64" rx="12" fill="#4338ca"/><path d="M9 46h46v8H9z" fill="#1e3a8a"/><circle cx="22" cy="25" r="7" fill="#fde68a"/><circle cx="42" cy="25" r="7" fill="#fecaca"/><path d="M10 45c0-9 5-14 12-14s12 5 12 14m-4 0c0-9 5-14 12-14s12 5 12 14" fill="#fff"/><path d="M32 10v10m-5-5h10" stroke="#fff" stroke-width="3" stroke-linecap="round"/>
  @else
    <rect width="64" height="64" rx="12" fill="#1d4ed8"/><path d="M32 12 49 19v12c0 11-7 18-17 23-10-5-17-12-17-23V19z" fill="#fff"/><path d="M25 32h14m-7-7v14" stroke="#1d4ed8" stroke-width="4" stroke-linecap="round"/>
  @endif
</svg>
@endif
