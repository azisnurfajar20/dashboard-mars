@extends('layouts.admin')

@section('title', 'Daftar Lead')

@section('content')
    <div class="d-flex justify-content-between flex-wrap align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0">Daftar Lead</h1>
        @include('marketing.pipeline._navigation')
    </div>

    @include('marketing.pipeline._filters', ['filterAction' => route('leads.index')])

    <div class="card">
        <div class="card-header">
            <h2 class="h5 card-title mb-0">Direktori Lead</h2>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <caption class="visually-hidden">Daftar lead yang dapat Anda akses</caption>
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Nama</th>
                            <th scope="col">Tahap</th>
                            <th scope="col">Prioritas</th>
                            <th scope="col">PIC</th>
                            <th scope="col">Periode</th>
                            <th scope="col">Program</th>
                            <th scope="col">Sumber</th>
                            <th scope="col">Tindak lanjut</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($leads as $lead)
                            <tr>
                                <th scope="row"><a href="{{ route('leads.show', $lead->id) }}">{{ $lead->full_name }}</a></th>
                                <td>{{ $stages[$lead->pipelineStage()] ?? $lead->status }}</td>
                                <td>@include('marketing.pipeline._priority')</td>
                                <td>{{ $lead->assignedUser?->name ?? '—' }}</td>
                                <td>{{ $lead->period?->name ?? '—' }}</td>
                                <td>{{ $lead->program?->name ?? '—' }}</td>
                                <td>{{ $lead->source?->name ?? '—' }}</td>
                                <td>@include('leads._time', ['date' => $lead->next_follow_up_at])</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="p-3">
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
