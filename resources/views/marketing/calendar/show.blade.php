@extends('layouts.admin')
@section('title', 'Detail Kegiatan')
@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0 text-break">{{ $event->title }}</h1>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('marketing.calendar.index', ['date' => $event->starts_at->setTimezone('Asia/Jakarta')->toDateString()]) }}">Kembali</a>
            <a class="btn btn-primary" href="{{ route('marketing.calendar.edit', $event) }}">Edit</a>
        </div>
    </div>
    <div class="card mb-3"><div class="card-body">
        <dl class="row g-2 mb-0">
            @foreach ([
                'Kategori' => config('mars_marketing.event_kinds.'.$event->kind, $event->kind),
                'Status' => config('mars_marketing.event_statuses.'.$event->status, $event->status),
                'Mulai (WIB)' => $event->starts_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'Selesai (WIB)' => $event->ends_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'PIC' => $event->assignee?->name, 'Lokasi' => $event->location, 'Target audiens' => $event->target_audience,
                'Pengulangan' => $event->recurrence ? config('mars_marketing.recurrence.'.$event->recurrence).' hingga '.$event->recurs_until : 'Sekali',
                'Pengingat' => $event->reminder_minutes === null ? null : $event->reminder_minutes.' menit sebelum kegiatan',
                'Deskripsi' => $event->notes,
            ] as $label => $value)
                <dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8 text-break">{{ $value ?? '—' }}</dd>
            @endforeach
        </dl>
        @if ($event->meeting_url)
            <a class="btn btn-outline-secondary mt-3" href="{{ $event->meeting_url }}" rel="noopener noreferrer">Buka tautan rapat</a>
        @endif
        @if ($lead)
            <a class="btn btn-outline-secondary mt-3" href="{{ route('leads.show', $lead) }}">Lihat lead</a>
        @endif
    </div></div>
    <form method="POST" action="{{ route('marketing.calendar.destroy', $event) }}">
        @csrf @method('DELETE')
        <button class="btn btn-outline-danger">Hapus kegiatan</button>
    </form>
@endsection
