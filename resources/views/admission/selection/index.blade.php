@extends('layouts.admin')
@section('title', 'Hasil Seleksi')
@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <h1 class="h3 mb-0">Hasil Seleksi</h1>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admission.selection.export', $filters) }}">Ekspor CSV</a>
            <a class="btn btn-outline-secondary" href="{{ route('admission.selection.export', $filters + ['format' => 'xlsx']) }}">Ekspor Excel</a>
            <a class="btn btn-outline-primary" href="{{ route('admission.selection.announcement') }}">Pengumuman kolektif</a>
        </div>
    </div>
    <div class="card mb-4"><div class="card-body">
        <form method="GET">
            <div class="row g-3">
                @include('marketing.partials.fields', ['fields' => [
                    'q' => ['label' => 'Nama atau nomor pendaftaran', 'type' => 'search', 'value' => $filters['q'] ?? null],
                    'program' => ['label' => 'Program', 'type' => 'select', 'options' => $programs, 'empty' => 'Semua', 'value' => $filters['program'] ?? null],
                    'outcome' => ['label' => 'Hasil', 'type' => 'select', 'options' => \App\Models\SelectionDecision::OUTCOMES, 'empty' => 'Semua', 'value' => $filters['outcome'] ?? null],
                ]])
            </div>
            <button class="btn btn-primary mt-3">Terapkan</button>
        </form>
    </div></div>

    <div class="card"><div class="card-body">
        <h2 class="h5">Kandidat seleksi · {{ $applications->total() }}</h2>
        @if ($applications->isNotEmpty())
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Draft</th>@can('mars.admission.decide')<th>Setujui</th>@endcan<th>Pendaftar</th><th>Program</th><th>Nilai interview</th><th>Hasil</th></tr></thead>
                    <tbody>
                        @foreach ($applications as $entry)
                            <tr>
                                <td>
                                    @if (in_array($entry->status, ['verified', 'interview_scheduled', 'selection_process', 'accepted', 'rejected'], true) && $entry->score !== null)
                                        <input class="form-check-input" type="checkbox" name="application_ids[]" value="{{ $entry->id }}" form="selection-draft" aria-label="Pilih untuk draft: {{ $entry->registration_number }}">
                                    @endif
                                </td>
                                @can('mars.admission.decide')
                                    <td>
                                        @if ($entry->decision_state === 'draft' && $entry->outcome !== 'pending')
                                            <input class="form-check-input" type="checkbox" name="decision_ids[]" value="{{ $entry->decision_id }}" form="selection-approve" aria-label="Setujui draft: {{ $entry->registration_number }}">
                                        @endif
                                    </td>
                                @endcan
                                <th scope="row"><a href="{{ route('admission.selection.show', $entry->id) }}">{{ $entry->full_name }}</a><div class="small">{{ $entry->registration_number }}</div></th>
                                <td>{{ $entry->program_name }}</td>
                                <td>{{ $entry->score ?? '—' }}</td>
                                <td>{{ \App\Models\SelectionDecision::OUTCOMES[$entry->outcome ?? 'pending'] ?? $entry->outcome }}
                                    @if ($entry->decision_state === 'draft') <span class="badge bg-warning text-dark">Draft</span> @endif
                                    @if ($entry->published_at) <span class="badge bg-success">Dipublikasikan</span> @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <form id="selection-draft" class="border-top pt-3 mb-3" method="POST" action="{{ route('admission.selection.draft') }}">
                @csrf
                <h3 class="h6">Buat draft untuk kandidat terpilih</h3>
                <div class="row g-3">
                    @include('admission.selection._decision-fields')
                </div>
                @error('application_ids') <p class="text-danger">{{ $message }}</p> @enderror
                <button class="btn btn-primary mt-3">Simpan draft</button>
            </form>
            @can('mars.admission.decide')
                <form id="selection-approve" method="POST" action="{{ route('admission.selection.approve') }}">
                    @csrf
                    @error('decision_ids') <p class="text-danger">{{ $message }}</p> @enderror
                    <button class="btn btn-outline-primary">Setujui draft terpilih</button>
                </form>
            @endcan
        @else
            <p class="mb-0 text-body-secondary">Belum ada kandidat seleksi yang cocok.</p>
        @endif
        {{ $applications->links('leads._pagination') }}
    </div></div>
@endsection
