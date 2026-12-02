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

    <a class="d-inline-block mb-3" href="{{ route('leads.index') }}">Kembali ke daftar lead</a>
    <div class="mars-page-heading mb-4">
        <h1 class="mb-0 mars-wrap">{{ $lead->full_name }}</h1>
        <a class="btn btn-primary" href="{{ route('leads.edit', $lead->id) }}">Edit lead</a>
    </div>

    <section class="card mb-4" aria-labelledby="lead-information">
        <div class="card-body">
            <h2 class="h5 mb-3" id="lead-information">Informasi lead</h2>
            <dl class="mars-field-grid mars-wrap mb-0">
                @foreach ($leadDetails as $label => $value)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd class="mb-0">{{ $value ?? 'Tidak tercatat' }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="lead-contact">
        <div class="card-body">
            <h2 class="h5 mb-3" id="lead-contact">Kontak</h2>
            @if ($lead->do_not_contact_at !== null)
                <p class="alert alert-warning">Jangan hubungi lead ini.</p>
            @endif
            <dl class="mars-field-grid mars-wrap mb-0">
                @foreach ($contactDetails as $label => $value)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd class="mb-0">{{ $value ?? 'Tidak tercatat' }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    <section class="card" aria-labelledby="lead-activity">
        <div class="card-body">
            <h2 class="h5 mb-3" id="lead-activity">Riwayat aktivitas</h2>
            <ul class="list-unstyled mb-0 mars-wrap" role="list">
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
