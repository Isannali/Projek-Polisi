<div class="mobile-menu-backdrop" aria-hidden="true"></div>
<nav class="mobile-bottom-nav" aria-label="Navigasi utama">
  @foreach (\App\Support\Menu::mobile(auth()->user()) as $slotMobile)
    @if ($slotMobile === null)
      <button class="mobile-nav-menu" type="button" aria-controls="mobile-navigation" aria-expanded="false">
        <span class="mobile-menu-icon"><svg class="icon" aria-hidden="true"><use href="#ic-menu"/></svg></span>Menu
      </button>
    @else
      <a href="{{ $slotMobile['url'] }}" @if ($slotMobile['aktif']) aria-current="page" @endif>
        <svg class="icon" aria-hidden="true"><use href="#{{ $slotMobile['ikon'] }}"/></svg><span>{{ $slotMobile['label'] }}</span>
      </a>
    @endif
  @endforeach
</nav>
<script src="/assets/js/mobile-navigation.js" defer></script>
