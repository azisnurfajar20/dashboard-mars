@php
    $fields = [
        'range' => ['Tanggal pembuatan lead', null],
        'period' => ['Periode penerimaan', 'Semua periode'],
        'school' => ['Asal sekolah', 'Semua sekolah'],
        'source' => ['Sumber lead', 'Semua sumber'],
        'pic' => ['Penanggung jawab (PIC)', 'Semua PIC'],
    ];
@endphp

<form class="card mb-4" method="GET" action="{{ route('dashboard') }}" aria-labelledby="dashboard-filters">
    <div class="card-body">
        <h2 class="h5 mb-2" id="dashboard-filters">Filter dasbor</h2>
        <p class="text-body-secondary mb-3" id="dashboard-range-hint">Rentang tanggal menyaring berdasarkan kapan lead dibuat, bukan tanggal tugas atau aktivitas.</p>
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
            @foreach ($fields as $key => [$label, $allLabel])
                @if ($key === 'pic' && $options[$key] === [])
                    @continue
                @endif
                <div class="col">
                    <label class="form-label" for="dashboard-filter-{{ $key }}">{{ $label }}</label>
                    <select class="form-select" id="dashboard-filter-{{ $key }}" name="{{ $key }}"
                            @if ($key === 'range') aria-describedby="dashboard-range-hint" @endif>
                        @if ($allLabel !== null && !array_key_exists('', $options[$key]))
                            <option value="" @selected((string) ($filters[$key] ?? '') === '')>{{ $allLabel }}</option>
                        @endif
                        @foreach ($options[$key] as $value => $optionLabel)
                            <option value="{{ $value }}" @selected((string) ($filters[$key] ?? '') === (string) $value)>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <button class="btn btn-primary" type="submit">Terapkan filter</button>
            <a class="btn btn-outline-secondary" href="{{ route('dashboard') }}">Reset filter</a>
        </div>
    </div>
</form>
