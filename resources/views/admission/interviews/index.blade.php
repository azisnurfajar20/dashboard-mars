@extends('layouts.admin')
@section('title', 'Interview')
@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <h1 class="h3 mb-0">Interview</h1>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admission.interviews.export', $filters) }}">Ekspor CSV</a>
            <a class="btn btn-primary" href="{{ route('admission.interviews.create') }}">Jadwalkan interview</a>
        </div>
    </div>
    <div class="card mb-4"><div class="card-body">
        <form method="GET">
            <div class="row g-3">
                @include('marketing.partials.fields', ['fields' => [
                    'q' => ['label' => 'Nama atau nomor pendaftaran', 'type' => 'search', 'value' => $filters['q'] ?? null],
                    'interviewer' => ['label' => 'Interviewer', 'type' => 'select', 'options' => $interviewers, 'empty' => 'Semua', 'value' => $filters['interviewer'] ?? null],
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => \App\Models\AdmissionInterview::STATUSES, 'empty' => 'Semua', 'value' => $filters['status'] ?? null],
                    'date' => ['label' => 'Tanggal atau bulan kalender (WIB)', 'type' => 'date', 'value' => $filters['date'] ?? null],
                    'view' => ['label' => 'Tampilan', 'type' => 'select', 'options' => ['list' => 'Daftar', 'calendar' => 'Kalender bulanan'], 'value' => $filters['view'] ?? 'list'],
                ]])
            </div>
            <button class="btn btn-primary mt-3">Terapkan</button>
        </form>
    </div></div>
    <div class="card"><div class="card-body">
        <h2 class="h5"> {{ $calendar ? 'Kalender Interview' : 'Daftar Interview' }} · {{ $calendar ? $entries->count() : $entries->total() }}</h2>
        @if ($calendar)
            @php($byDay = $entries->groupBy(fn ($entry) => $entry->starts_at?->setTimezone('Asia/Jakarta')->toDateString()))
            <div class="d-flex gap-2 mb-3">
                <a class="btn btn-outline-secondary" href="{{ route('admission.interviews.index', array_replace($filters, ['date' => $month->subMonth()->toDateString()])) }}">Sebelumnya</a>
                <span class="align-self-center">{{ $month->locale('id')->isoFormat('MMMM Y') }}</span>
                <a class="btn btn-outline-secondary" href="{{ route('admission.interviews.index', array_replace($filters, ['date' => $month->addMonth()->toDateString()])) }}">Berikutnya</a>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-top mb-0">
                    <caption class="visually-hidden">Jadwal interview dalam WIB</caption>
                    <thead><tr>
                        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $label)
                            <th scope="col">{{ $label }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach (array_chunk($days, 7) as $week)
                            <tr>
                                @foreach ($week as $day)
                                    @php($appointments = $byDay->get($day->toDateString(), collect()))
                                    <td @class(['table-light' => !$day->isSameMonth($month)])>
                                        <a class="fw-semibold" href="{{ route('admission.interviews.index', array_replace($filters, ['date' => $day->toDateString(), 'view' => 'list'])) }}"
                                           aria-label="Lihat jadwal {{ $day->format('d/m/Y') }}">{{ $day->format('j') }}</a>
                                        @foreach ($appointments->take(3) as $entry)
                                            <div class="small mt-1"><a class="text-break" href="{{ route('admission.interviews.show', $entry) }}">{{ $entry->starts_at->setTimezone('Asia/Jakarta')->format('H:i') }} � {{ $entry->full_name }}</a></div>
                                        @endforeach
                                        @if ($appointments->count() > 3)
                                            <a class="small" href="{{ route('admission.interviews.index', array_replace($filters, ['date' => $day->toDateString(), 'view' => 'list'])) }}">Lihat {{ $appointments->count() - 3 }} lainnya</a>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($entries->isEmpty())
                <p class="mt-3 mb-0 text-body-secondary">Belum ada jadwal pada bulan ini.</p>
            @endif
        @else
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead><tr><th>Pendaftar</th><th>Program</th><th>Jadwal WIB</th><th>Interviewer</th><th>Status</th><th>Nilai</th></tr></thead>
                    <tbody>
                        @forelse ($entries as $entry)
                            <tr><th scope="row"><a href="{{ route('admission.interviews.show', $entry) }}">{{ $entry->full_name }}</a><div class="small">{{ $entry->registration_number }}</div></th><td>{{ $entry->program_name }}</td><td>{{ $entry->starts_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '—' }}</td><td>{{ $entry->interviewer_name ?? '—' }}</td><td>{{ \App\Models\AdmissionInterview::STATUSES[$entry->status] ?? $entry->status }}</td><td>{{ $entry->score ?? '—' }}</td></tr>
                        @empty
                            <tr><td colspan="6" class="text-body-secondary">Tidak ada interview yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
        @unless ($calendar) {{ $entries->links('leads._pagination') }} @endunless
    </div></div>
@endsection
