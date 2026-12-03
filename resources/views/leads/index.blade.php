@extends('layouts.admin')

@section('title', 'Daftar Lead')

@section('content')
    @php
        $filters = array_filter(request()->only(['q', 'period', 'priority']), fn ($value) => is_string($value) && $value !== '');
        $priorities = ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'];
        $priorityColors = ['hot' => 'danger', 'warm' => 'warning', 'cold' => 'info'];
    @endphp

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Daftar Lead</h1>
            <p class="text-muted mb-0">Temukan dan kelola calon mahasiswa yang dapat Anda akses.</p>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-primary" href="{{ route('leads.create') }}">
                <i class="bi bi-person-plus me-2" aria-hidden="true"></i>Tambah lead
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div class="row align-items-center">
                <div class="col">
                    <h2 class="h5 card-title mb-0">Direktori Lead</h2>
                </div>
                <div class="col-12 col-xxl-auto">
                    <form method="GET" action="{{ route('leads.index') }}" class="d-flex flex-wrap gap-2" role="search" aria-label="Cari dan saring lead">
                        <div class="position-relative">
                            <input class="form-control form-control-sm pe-4" type="search" name="q" maxlength="160"
                                   value="{{ $filters['q'] ?? '' }}" placeholder="Cari nama lead…" aria-label="Nama lead">
                            <i class="bi bi-search position-absolute top-50 end-0 translate-middle-y me-2 text-muted pe-none" aria-hidden="true"></i>
                        </div>
                        <select class="form-select form-select-sm w-auto mw-100" name="period" aria-label="Periode penerimaan">
                            <option value="">Semua periode</option>
                            @foreach ($periods as $period)
                                <option value="{{ $period->id }}" @selected(($filters['period'] ?? '') === (string) $period->id)>{{ $period->name }}</option>
                            @endforeach
                        </select>
                        <select class="form-select form-select-sm w-auto mw-100" name="priority" aria-label="Prioritas">
                            <option value="">Semua prioritas</option>
                            @foreach ($priorities as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['priority'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-sm btn-primary" type="submit">Terapkan filter</button>
                        @if ($filters)
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('leads.index') }}">Reset filter</a>
                        @endif
                    </form>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <caption class="visually-hidden">Nama, periode penerimaan, dan prioritas lead</caption>
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Nama</th>
                            <th scope="col">Periode</th>
                            <th scope="col">Prioritas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($leads as $lead)
                            <tr>
                                <th scope="row"><a href="{{ route('leads.show', $lead->id) }}">{{ $lead->full_name }}</a></th>
                                <td>{{ $lead->period?->name ?? '—' }}</td>
                                <td>
                                    @if (isset($priorities[$lead->priority]))
                                        <span class="badge bg-{{ $priorityColors[$lead->priority] }}-subtle text-{{ $priorityColors[$lead->priority] }}-emphasis">{{ $priorities[$lead->priority] }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="p-3">
                                    <p class="fw-semibold mb-1">Tidak ada lead di halaman ini</p>
                                    <p class="mb-0 text-body-secondary">{{ $filters ? 'Coba ubah pencarian atau reset filter.' : 'Lead yang tersedia akan muncul di sini.' }}</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $leads->links('leads._pagination') }}
        </div>
    </div>
@endsection
