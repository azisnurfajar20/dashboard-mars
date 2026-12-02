@extends('layouts.admin')

@section('title', 'Daftar Lead')

@section('content')
    @php
        $filters = array_filter(request()->only(['q', 'period', 'priority']), fn ($value) => is_string($value) && $value !== '');
        $priorities = ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'];
    @endphp

    <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 mb-0">Daftar Lead</h1>
            <p class="mb-0 text-body-secondary">Temukan dan kelola calon mahasiswa yang dapat Anda akses.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('leads.create') }}"><i class="bi bi-person-plus me-2" aria-hidden="true"></i>Tambah lead</a>
    </header>

    <form method="GET" action="{{ route('leads.index') }}" class="card table-controls mb-4" role="search" aria-label="Cari dan saring lead">
        <div class="card-body">
            <div class="mars-field-grid">
                <div>
                    <label class="form-label" for="lead-search">Nama lead</label>
                    <input class="form-control" id="lead-search" type="search" name="q" maxlength="160" value="{{ $filters['q'] ?? '' }}">
                </div>
                <div>
                    <label class="form-label" for="lead-period">Periode penerimaan</label>
                    <select class="form-select" id="lead-period" name="period">
                        <option value="">Semua periode</option>
                        @foreach ($periods as $period)
                            <option value="{{ $period->id }}" @selected(($filters['period'] ?? '') === (string) $period->id)>{{ $period->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="lead-priority">Prioritas</label>
                    <select class="form-select" id="lead-priority" name="priority">
                        <option value="">Semua prioritas</option>
                        @foreach ($priorities as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['priority'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-2" aria-hidden="true"></i>Terapkan filter</button>
                @if ($filters)
                    <a class="btn btn-outline-secondary" href="{{ route('leads.index') }}">Reset filter</a>
                @endif
            </div>
        </div>
    </form>

    @if ($leads->isEmpty())
        <section class="card mb-4" aria-labelledby="leads-empty">
            <div class="card-body">
                <h2 class="h5" id="leads-empty">Tidak ada lead di halaman ini</h2>
                <p class="mb-0 text-body-secondary">{{ $filters ? 'Coba ubah pencarian atau reset filter.' : 'Lead yang tersedia akan muncul di sini.' }}</p>
            </div>
        </section>
    @else
        <div class="card mb-4">
            <div class="table-responsive">
                <table class="table table-hover mars-lead-table align-middle mb-0">
                    <caption class="visually-hidden">Nama, periode penerimaan, dan prioritas lead</caption>
                    <thead>
                        <tr>
                            <th scope="col">Nama</th>
                            <th scope="col">Periode</th>
                            <th scope="col">Prioritas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leads as $lead)
                            <tr>
                                <th scope="row"><a href="{{ route('leads.show', $lead->id) }}">{{ $lead->full_name }}</a></th>
                                <td>{{ $lead->period?->name ?? '—' }}</td>
                                <td>{{ $priorities[$lead->priority] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{ $leads->links('leads._pagination') }}
@endsection
