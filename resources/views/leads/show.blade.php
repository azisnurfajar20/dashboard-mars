@extends('layouts.admin')

@section('title', 'Detail Lead')

@section('content')
    @php
        $leadDetails = [
            'Periode penerimaan' => $lead->period?->name,
            'Program studi' => $lead->program?->name,
            'Sekolah asal' => $lead->school?->name,
            'Sumber lead' => $lead->source?->name,
            'Prioritas' => ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'][$lead->priority] ?? null,
            'Penanggung jawab' => $lead->assignedUser?->name,
        ];
        $contactDetails = [
            'Nomor WhatsApp' => $lead->whatsapp,
            'Email' => $lead->email,
            'Domisili' => $lead->domicile,
        ];
        $activityLabels = [
            'lead_created' => 'Lead dibuat',
            'contact_opted_out' => 'Kontak dinonaktifkan',
            'contact_opted_in' => 'Kontak diaktifkan kembali',
            'task_completed' => 'Tugas diselesaikan',
        ];
    @endphp

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0 text-break">{{ $lead->full_name }}</h1>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('leads.index') }}"><i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Daftar Lead</a>
            <a class="btn btn-primary" href="{{ route('leads.edit', $lead->id) }}">Edit lead</a>
        </div>
    </div>

    <section class="card mb-4" aria-labelledby="lead-information">
        <div class="card-header">
            <h2 class="h5 card-title mb-0" id="lead-information">Informasi lead</h2>
        </div>
        <div class="card-body">
            <dl class="row g-3 mb-0 text-break">
                @foreach ($leadDetails as $label => $value)
                    <div class="col-md-6 col-xl-4">
                        <dt>{{ $label }}</dt>
                        <dd class="mb-0">{{ $value ?? 'Tidak tercatat' }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="lead-contact">
        <div class="card-header">
            <h2 class="h5 card-title mb-0" id="lead-contact">Kontak</h2>
        </div>
        <div class="card-body">
            @if ($lead->do_not_contact_at !== null)
                <p class="alert alert-warning">Jangan hubungi lead ini.</p>
            @endif
            <dl class="row g-3 mb-0 text-break">
                @foreach ($contactDetails as $label => $value)
                    <div class="col-md-6 col-xl-4">
                        <dt>{{ $label }}</dt>
                        <dd class="mb-0">{{ $value ?? 'Tidak tercatat' }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    <section class="card" aria-labelledby="lead-activity">
        <div class="card-header">
            <h2 class="h5 card-title mb-0" id="lead-activity">Riwayat aktivitas</h2>
        </div>
        <div class="card-body">
            <ul class="list-unstyled mb-0 text-break" role="list">
                @forelse ($activities as $activity)
                    <li class="py-3 border-top">
                        <p class="fw-semibold mb-1">{{ $activityLabels[$activity->type] ?? 'Aktivitas lead' }}</p>
                        <p class="text-body-secondary small mb-1">
                            @include('leads._time', ['date' => $activity->occurred_at])
                            @if ($activity->actor?->name)
                                · {{ $activity->actor->name }}
                            @endif
                        </p>
                        @if (filled($activity->notes))
                            <p class="mb-0">{{ $activity->notes }}</p>
                        @endif
                    </li>
                @empty
                    <li class="text-body-secondary">Belum ada aktivitas untuk lead ini.</li>
                @endforelse
            </ul>
            @if ($activities->hasPages() || ! $activities->onFirstPage())
                <div class="mt-3">
                    {{ $activities->links('leads._pagination') }}
                </div>
            @endif
        </div>
    </section>
@endsection
