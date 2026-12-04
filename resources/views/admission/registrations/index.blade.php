@extends('layouts.admin')
@section('title', 'Registrasi')
@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0">Registrasi</h1>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admission.registrations.export', request()->only('q', 'status')) }}">Ekspor CSV</a>
            <a class="btn btn-primary" href="{{ route('admission.registrations.create') }}">Buka registrasi</a>
        </div>
    </div>
    <div class="row g-3 mb-4">
        @foreach (['pending', 'confirmed', 'in_progress', 'registered'] as $state)
            <div class="col-6 col-md-3">
                <div class="card h-100"><div class="card-body">
                    <p class="text-body-secondary mb-1">{{ $statuses[$state] }}</p>
                    <strong class="h4">{{ $overview[$state] ?? 0 }}</strong>
                </div></div>
            </div>
        @endforeach
    </div>
    <div class="card mb-4"><div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            @include('marketing.partials.fields', ['fields' => [
                'q' => ['label' => 'Nama atau nomor registrasi', 'type' => 'search', 'value' => request('q')],
                'status' => ['label' => 'Status', 'type' => 'select', 'options' => $statuses, 'value' => request('status'), 'empty' => 'Semua', 'class' => 'col-md-4'],
            ]])
            <div class="col-auto"><button class="btn btn-primary">Terapkan</button></div>
        </form>
    </div></div>
    <div class="card"><div class="card-body"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Nomor</th><th scope="col">Peserta</th><th scope="col">Program</th><th scope="col">Batch</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <th scope="row"><a href="{{ route('admission.registrations.show', $row) }}">{{ $row->registration_number ?? 'REG-'.$row->id }}</a></th>
                        <td>{{ $row->application->lead?->full_name ?? 'Lead diarsipkan' }}</td>
                        <td>{{ $row->application->program?->name }}</td>
                        <td>{{ $row->batch?->name ?? '—' }}</td>
                        <td>{{ $statuses[$row->status] ?? $row->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-body-secondary">Belum ada registrasi yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div></div></div>
    {{ $rows->links('leads._pagination') }}
@endsection
