@if ($paginator->hasPages())
  <nav class="senlert-pagination" role="navigation" aria-label="Navigasi halaman">
    <p class="senlert-pagination-summary" aria-live="polite">
      Menampilkan {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} dari {{ number_format($paginator->total(), 0, ',', '.') }} hasil
    </p>
    <div class="senlert-pagination-links">
      @if ($paginator->onFirstPage())
        <span class="senlert-page-item is-disabled" aria-disabled="true">Sebelumnya</span>
      @else
        <a class="senlert-page-item" href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>
      @endif

      @if (isset($elements) && is_array($elements))
        @foreach ($elements as $element)
          @if (is_string($element))
            <span class="senlert-page-dots" aria-disabled="true">{{ $element }}</span>
          @endif

          @if (is_array($element))
            @foreach ($element as $page => $url)
              @if ($page == $paginator->currentPage())
                <span class="senlert-page-item is-active" aria-current="page">{{ $page }}</span>
              @else
                <a class="senlert-page-item" href="{{ $url }}">{{ $page }}</a>
              @endif
            @endforeach
          @endif
        @endforeach
      @endif

      @if ($paginator->hasMorePages())
        <a class="senlert-page-item" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>
      @else
        <span class="senlert-page-item is-disabled" aria-disabled="true">Berikutnya</span>
      @endif
    </div>
  </nav>
@endif
