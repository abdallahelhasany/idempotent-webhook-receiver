@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagination">
        <span class="meta">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ number_format($paginator->total()) }} events</span>
        <span class="pagination-links">
            @if ($paginator->onFirstPage())
                <span class="btn btn-secondary is-disabled">Previous</span>
            @else
                <a class="btn btn-secondary" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>
            @endif
            @if ($paginator->hasMorePages())
                <a class="btn btn-secondary" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
            @else
                <span class="btn btn-secondary is-disabled">Next</span>
            @endif
        </span>
    </nav>
@endif
