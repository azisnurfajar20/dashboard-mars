@if ($paginator->hasPages() || ! $paginator->onFirstPage())
    <nav class="d-flex flex-wrap align-items-center gap-3" aria-label="Paginasi hasil">
        @if ($paginator->previousPageUrl())
            <a class="btn btn-outline-secondary" href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>
        @endif
        <span class="small text-body-secondary" aria-current="page">Halaman {{ $paginator->currentPage() }}</span>
        @if ($paginator->nextPageUrl())
            <a class="btn btn-outline-secondary" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>
        @endif
    </nav>
@endif
