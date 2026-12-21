@if ($paginator->hasPages())
  <nav class="master-pagination" role="navigation" aria-label="Navigasi halaman satuan">
    <p aria-live="polite">
      Menampilkan {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} dari {{ $paginator->total() }} satuan
    </p>
    <div class="master-pagination-links">
      @if ($paginator->onFirstPage())
        <span aria-disabled="true">Sebelumnya</span>
      @else
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>
      @endif
      @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>
      @else
        <span aria-disabled="true">Berikutnya</span>
      @endif
    </div>
  </nav>
@endif
