@extends('layouts.admin')
@section('title', 'Pendaftar')
@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <h1 class="h3 mb-0">Pendaftar</h1>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admission.applicants.export', $filters) }}">Ekspor CSV</a>
            <a class="btn btn-outline-secondary" href="{{ route('admission.applicants.export', $filters + ['format' => 'xlsx']) }}">Ekspor Excel</a>
            <a class="btn btn-primary" href="{{ route('admission.applicants.create') }}">Tambah pendaftar</a>
        </div>
    </div>
    <div class="row g-3 mb-4">
        @foreach (['submitted', 'under_verification', 'interview_scheduled', 'registered'] as $state)
            <div class="col-sm-6 col-xl-3"><div class="card"><div class="card-body">
                <p class="text-body-secondary mb-1">{{ \App\Models\Application::STATUSES[$state] }}</p>
                <strong class="h4">{{ $overview[$state] ?? 0 }}</strong>
            </div></div></div>
        @endforeach
    </div>
    <div class="card mb-4"><div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            @include('marketing.partials.fields', ['fields' => [
                'q' => ['label' => 'Cari nama atau nomor pendaftaran', 'type' => 'search', 'value' => $filters['q'] ?? null, 'class' => 'col-md-4'],
                'program_id' => ['label' => 'Program', 'type' => 'select', 'options' => $programs, 'value' => $filters['program_id'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-4'],
                'admission_period_id' => ['label' => 'Periode', 'type' => 'select', 'options' => $periods, 'value' => $filters['admission_period_id'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-4'],
                'status' => ['label' => 'Status', 'type' => 'select', 'options' => \App\Models\Application::STATUSES, 'value' => $filters['status'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-4'],
                'sort' => ['label' => 'Urutan', 'type' => 'select', 'options' => ['newest' => 'Terbaru', 'oldest' => 'Terlama', 'number' => 'Nomor pendaftaran'], 'value' => $filters['sort'] ?? 'newest', 'class' => 'col-md-4'],
                'archived' => ['label' => 'Arsip', 'type' => 'select', 'options' => ['0' => 'Aktif', '1' => 'Diarsipkan'], 'value' => $filters['archived'] ?? '0', 'class' => 'col-md-4'],
            ]])
            <div class="col-auto"><button class="btn btn-primary">Terapkan filter</button></div>
        </form>
    </div></div>
    <div class="card mb-4"><div class="card-body">
        <form method="POST" enctype="multipart/form-data" action="{{ route('admission.applicants.import') }}">
            @csrf
            <label class="form-label fw-semibold" for="spreadsheet">Impor CSV atau XLSX</label>
            <input name="spreadsheet" id="spreadsheet" type="file" accept=".csv,.xlsx" required
                   @class(['form-control', 'is-invalid' => $errors->has('spreadsheet')]) aria-describedby="spreadsheet-hint">
            @error('spreadsheet')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <p id="spreadsheet-hint" class="form-text">Maksimal 500 baris dan 4 MB. Isi header wajib <code>full_name,program_id,admission_period_id</code>. Kolom lain opsional. Tanggal lahir memakai teks YYYY-MM-DD.</p>
            <details class="mb-3"><summary>Kolom yang tersedia</summary>
                <code class="text-break">{{ implode(', ', \App\Services\AdmissionApplicantSpreadsheet::COLUMNS) }}</code>
            </details>
            <button class="btn btn-outline-primary">Impor</button>
        </form>
    </div></div>
    @error('applicants') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
    <form class="card mb-4" method="POST" action="{{ route('admission.applicants.bulk') }}">
        @csrf
        <div class="card-body"><div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th scope="col">Pilih</th><th scope="col">Nomor</th><th scope="col">Nama</th><th scope="col">Program</th><th scope="col">Periode</th><th scope="col">PIC</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse ($applicants as $record)
                        <tr>
                            <td>
                                @if (! $record->archived_at && in_array($record->status, \App\Services\AdmissionApplicantWorkflow::VERIFICATION_STATES, true))
                                    <input type="checkbox" class="form-check-input" name="applicants[]" value="{{ $record->id }}" aria-label="Pilih {{ $record->registration_number }}">
                                @endif
                            </td>
                            <th scope="row"><a href="{{ route('admission.applicants.show', $record) }}">{{ $record->registration_number }}</a></th>
                            <td>{{ $record->lead?->full_name }}</td>
                            <td>{{ $record->program?->name }}</td>
                            <td>{{ $record->period?->name }}</td>
                            <td>{{ $record->assignee?->name ?? '—' }}</td>
                            <td><span class="badge bg-secondary">{{ \App\Models\Application::STATUSES[$record->status] ?? $record->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-body-secondary">Belum ada pendaftar yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
        @if ($applicants->contains(fn ($record) => ! $record->archived_at && in_array($record->status, \App\Services\AdmissionApplicantWorkflow::VERIFICATION_STATES, true)))
            <div class="card-footer"><button class="btn btn-outline-primary">Tinjau pendaftar terpilih</button></div>
        @endif
    </form>
    {{ $applicants->links('leads._pagination') }}
@endsection
