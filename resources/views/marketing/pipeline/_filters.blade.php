@php
    $filterOptions = [
        'period' => ['Periode penerimaan', $periods->pluck('name', 'id')],
        'stage' => ['Tahap pipeline', $stages],
        'priority' => ['Prioritas', ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold']],
        'source' => ['Sumber lead', $sources->pluck('name', 'id')],
        'program' => ['Program studi', $programs->pluck('name', 'id')],
    ];
    if ($pics->isNotEmpty()) {
        $filterOptions['pic'] = ['PIC Marketing', $pics->pluck('name', 'id')];
    }
@endphp

<div class="card mb-4">
    <div class="card-header">
        <h2 class="h5 card-title mb-0">Pencarian dan filter</h2>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ $filterAction }}" role="search" aria-label="Cari dan saring lead">
            <div class="row g-3">
                <div class="col-md-6 col-xl-3">
                    <label class="form-label" for="lead-filter-q">Cari lead</label>
                    <input class="form-control" id="lead-filter-q" type="search" name="q" maxlength="160"
                           value="{{ $filters['q'] ?? '' }}" placeholder="Nama, email, atau WhatsApp">
                </div>
                @foreach ($filterOptions as $key => [$label, $options])
                    <div class="col-md-6 col-xl-3">
                        <label class="form-label" for="lead-filter-{{ $key }}">{{ $label }}</label>
                        <select class="form-select" id="lead-filter-{{ $key }}" name="{{ $key }}">
                            <option value="">Semua</option>
                            @foreach ($options as $value => $text)
                                <option value="{{ $value }}" @selected(($filters[$key] ?? '') === (string) $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="col-md-6 col-xl-3">
                    <label class="form-label" for="lead-filter-sort">Urutan</label>
                    <select class="form-select" id="lead-filter-sort" name="sort">
                        @foreach ($sortOptions as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['sort'] ?? 'newest') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary">Terapkan filter</button>
                @if ($filters)
                    <a class="btn btn-outline-secondary" href="{{ $filterAction }}">Reset filter</a>
                @endif
            </div>
        </form>
    </div>
</div>
