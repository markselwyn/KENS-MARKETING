<nav class="security-pagination" aria-label="Audit pagination" tabindex="-1">
    <p>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</p>
    <div class="security-page-controls">
        @if($paginator->onFirstPage())
            <span aria-disabled="true">&laquo; Previous</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">&laquo; Previous</a>
        @endif

        @if($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">Next &raquo;</a>
        @else
            <span aria-disabled="true">Next &raquo;</span>
        @endif
    </div>
</nav>
