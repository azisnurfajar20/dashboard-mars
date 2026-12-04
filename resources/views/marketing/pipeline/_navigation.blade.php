<div class="d-flex flex-wrap gap-2">
    <div class="d-flex flex-wrap gap-2" role="group" aria-label="Tampilan pipeline">
        <a class="btn btn-outline-primary @if (request()->routeIs('marketing.pipeline.index')) active @endif" href="{{ route('marketing.pipeline.index', $filters) }}" @if (request()->routeIs('marketing.pipeline.index')) aria-current="page" @endif>
            <i class="bi bi-grid me-1" aria-hidden="true"></i>Kanban
        </a>
        <a class="btn btn-outline-primary @if (request()->routeIs('leads.index')) active @endif" href="{{ route('leads.index', $filters) }}" @if (request()->routeIs('leads.index')) aria-current="page" @endif>
            <i class="bi bi-table me-1" aria-hidden="true"></i>Daftar
        </a>
    </div>
    <a class="btn btn-outline-secondary" href="{{ route('marketing.pipeline.import') }}">Impor CSV</a>
    <a class="btn btn-outline-secondary" href="{{ route('marketing.pipeline.export', $filters) }}">Ekspor CSV</a>
    <a class="btn btn-primary" href="{{ route('leads.create') }}">
        <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Tambah lead
    </a>
</div>
