<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3">
    <div class="text-muted">
        @if ($paginator->firstItem() !== null)
            Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }} hasil
        @else
            {{ $paginator->total() }} hasil
        @endif
    </div>
    @if ($paginator->hasPages() || ! $paginator->onFirstPage())
        <nav aria-label="Paginasi hasil">
            <ul class="pagination pagination-sm mb-0">
                @if ($paginator->previousPageUrl())
                    <li class="page-item">
                        <a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                    </li>
                @else
                    <li class="page-item disabled"><span class="page-link">Sebelumnya</span></li>
                @endif
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li class="page-item disabled"><span class="page-link">{{ $element }}</span></li>
                    @else
                        @foreach ($element as $page => $url)
                            @if ($page === $paginator->currentPage())
                                <li class="page-item active"><span class="page-link" aria-current="page">{{ $page }}</span></li>
                            @else
                                <li class="page-item"><a class="page-link" href="{{ $url }}" aria-label="Halaman {{ $page }}">{{ $page }}</a></li>
                            @endif
                        @endforeach
                    @endif
                @endforeach
                @if ($paginator->nextPageUrl())
                    <li class="page-item">
                        <a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>
                    </li>
                @else
                    <li class="page-item disabled"><span class="page-link">Berikutnya</span></li>
                @endif
            </ul>
        </nav>
    @endif
</div>
