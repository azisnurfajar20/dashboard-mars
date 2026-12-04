@extends('layouts.admin')
@section('title', $event->exists ? 'Edit Kegiatan' : 'Tambah Kegiatan')
@section('content')
    <h1 class="h3 mb-4">@yield('title')</h1>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $event->exists ? route('marketing.calendar.update', $event) : route('marketing.calendar.store') }}">
            @csrf
            @if ($event->exists) @method('PUT') @endif
            @php
                $fields = [
                    'title' => ['label' => 'Judul kegiatan', 'value' => $event->title, 'required' => true],
                    'kind' => ['label' => 'Kategori', 'type' => 'select', 'options' => config('mars_marketing.event_kinds'), 'value' => $event->kind, 'required' => true],
                    'starts_at' => ['label' => 'Mulai (WIB)', 'type' => 'datetime-local', 'value' => $event->starts_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'), 'required' => true],
                    'ends_at' => ['label' => 'Selesai (WIB)', 'type' => 'datetime-local', 'value' => $event->ends_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')],
                    'location' => ['label' => 'Lokasi', 'value' => $event->location],
                    'meeting_url' => ['label' => 'Link rapat', 'type' => 'url', 'value' => $event->meeting_url],
                    'target_audience' => ['label' => 'Target audiens', 'value' => $event->target_audience],
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => config('mars_marketing.event_statuses'), 'value' => $event->status, 'required' => true],
                    'reminder_minutes' => ['label' => 'Pengingat di kalender (menit sebelum mulai)', 'type' => 'number', 'value' => $event->reminder_minutes],
                    'recurrence' => ['label' => 'Pengulangan', 'type' => 'select', 'options' => config('mars_marketing.recurrence'), 'value' => $event->recurrence, 'empty' => 'Sekali'],
                    'recurs_until' => ['label' => 'Ulangi sampai tanggal', 'type' => 'date', 'value' => $event->recurs_until],
                    'notes' => ['label' => 'Deskripsi', 'type' => 'textarea', 'value' => $event->notes, 'class' => 'col-12'],
                ];
                if ($users->isNotEmpty()) {
                    $fields['assigned_user_id'] = ['label' => 'PIC', 'type' => 'select', 'options' => $users, 'value' => $event->assigned_user_id, 'empty' => 'Saya'];
                }
            @endphp
            <div class="row g-3">@include('marketing.partials.fields', ['fields' => $fields])</div>
            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-primary">Simpan</button>
                <a class="btn btn-outline-secondary" href="{{ $event->exists ? route('marketing.calendar.show', $event) : route('marketing.calendar.index') }}">Batal</a>
            </div>
        </form>
    </div></div>
@endsection
