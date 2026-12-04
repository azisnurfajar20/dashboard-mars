@extends('layouts.admin')
@section('title', 'Detail Interview')
@section('content')
    @php
        $open = in_array($interview->status, ['scheduled', 'rescheduled', 'in_progress'], true);
        $isInterviewer = auth()->id() === $interview->interviewer_id || auth()->user()->can('mars.admission.decide');
        $canSchedule = in_array($interview->status, ['unscheduled', 'scheduled', 'rescheduled', 'no_show'], true);
        $invitation = in_array($interview->status, ['scheduled', 'rescheduled'], true) && $interview->starts_at && ! $application->do_not_contact_at
            ? \App\Support\WhatsApp::url($application->whatsapp, 'Halo '.$application->full_name.', jadwal interview Anda '.$interview->starts_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB.') : null;
    @endphp
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <h1 class="h3 mb-0 text-break">{{ $application->full_name }}</h1>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admission.applicants.show', $application->id) }}">Detail pendaftar</a>
            @if ($interview->status === 'completed')
                <a class="btn btn-primary" href="{{ route('admission.selection.show', $application->id) }}">Hasil seleksi</a>
            @endif
        </div>
    </div>
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Informasi interview</h2>
        <dl class="row g-2">
            @foreach ([
                'Nomor pendaftaran' => $application->registration_number, 'Program' => $application->program_name,
                'Status' => \App\Models\AdmissionInterview::STATUSES[$interview->status] ?? $interview->status,
                'Interviewer' => $interviewers[$interview->interviewer_id] ?? null,
                'Metode' => \App\Models\AdmissionInterview::MODES[$interview->mode] ?? $interview->mode,
                'Mulai (WIB)' => $interview->starts_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'Selesai (WIB)' => $interview->ends_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'Lokasi atau link' => $interview->location_or_link,
                'Nilai akhir' => $interview->score,
                'Rekomendasi' => \App\Models\AdmissionInterview::RECOMMENDATIONS[$interview->recommendation] ?? $interview->recommendation,
                'Catatan' => $interview->notes,
            ] as $label => $value)
                <dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8 text-break">{{ $value ?? '—' }}</dd>
            @endforeach
        </dl>
        @if ($invitation)
            <a class="btn btn-outline-primary" href="{{ $invitation }}" rel="noopener noreferrer">Buka undangan WhatsApp</a>
        @endif
        @if (in_array($interview->status, ['scheduled', 'rescheduled'], true) && $interview->starts_at && !$application->do_not_contact_at)
            <a class="btn btn-outline-secondary" href="{{ route('admission.interviews.message', $interview) }}">Pilih template pesan</a>
        @endif
    </div></div>

    @if ($canSchedule)
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Jadwalkan ulang peserta ini</h2>
            <form method="POST" action="{{ route('admission.interviews.reschedule', $interview) }}">
                @csrf @method('PATCH')
                @include('admission.interviews._schedule')
                @error('application_ids') <p class="text-danger">{{ $message }}</p> @enderror
                <button class="btn btn-outline-primary mt-3">Perbarui jadwal</button>
            </form>
        </div></div>
    @endif

    @if ($open && $isInterviewer)
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Penilaian</h2>
            <form method="POST" action="{{ route('admission.interviews.assess', $interview) }}">
                @csrf
                <div class="row g-3">
                    @foreach ($criteria as $key => $item)
                        <div class="col-sm-6">
                            <label class="form-label" for="score-{{ $key }}">{{ $item['label'] }} · Bobot {{ $item['weight'] }}</label>
                            <input class="form-control" id="score-{{ $key }}" type="number" min="0" max="{{ $item['maximum'] }}" step="0.01" name="criteria[{{ $key }}]" value="{{ old('criteria.'.$key) }}" required>
                            @error('criteria.'.$key) <p class="text-danger">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    @include('marketing.partials.fields', ['fields' => [
                        'recommendation' => ['label' => 'Rekomendasi', 'type' => 'select', 'options' => \App\Models\AdmissionInterview::RECOMMENDATIONS, 'required' => true],
                        'notes' => ['label' => 'Catatan interviewer', 'type' => 'textarea', 'value' => $interview->notes],
                    ]])
                </div>
                <button class="btn btn-primary mt-3">Selesaikan interview dan simpan penilaian</button>
            </form>
        </div></div>
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Ubah status interview</h2>
            <form method="POST" action="{{ route('admission.interviews.status', $interview) }}">
                @csrf @method('PATCH')
                <div class="row g-3">
                    @include('marketing.partials.fields', ['fields' => [
                        'status' => ['label' => 'Status', 'type' => 'select', 'options' => ['in_progress' => 'Berlangsung', 'no_show' => 'Tidak hadir', 'cancelled' => 'Dibatalkan'], 'required' => true],
                        'reason' => ['label' => 'Alasan', 'type' => 'textarea'],
                    ]])
                </div>
                <button class="btn btn-outline-primary mt-3">Ubah status</button>
            </form>
        </div></div>
    @elseif ($interview->assessment)
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Rincian nilai</h2>
            <dl class="row">
                @foreach ($interview->assessment as $item)
                    <dt class="col-sm-6">{{ $item['label'] }}</dt><dd class="col-sm-6">{{ $item['score'] }} / {{ $item['maximum'] }} · Bobot {{ $item['weight'] }}</dd>
                @endforeach
            </dl>
        </div></div>
    @endif

    <div class="card"><div class="card-body">
        <h2 class="h5">Riwayat interview</h2>
        @forelse ($history as $event)
            @php($metadata = json_decode($event->metadata ?? '{}', true))
            <div class="border-bottom py-2">
                {{ $event->action }} · {{ $event->actor_name ?? '—' }} · {{ \Carbon\CarbonImmutable::parse($event->occurred_at, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                @if (isset($metadata['previous']['starts_at'], $metadata['starts_at']))
                    <div class="small">Jadwal sebelumnya: {{ \Carbon\CarbonImmutable::parse($metadata['previous']['starts_at'], config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB · Jadwal baru: {{ \Carbon\CarbonImmutable::parse($metadata['starts_at'], config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
                @endif
            </div>
        @empty
            <p class="text-body-secondary mb-0">Belum ada riwayat perubahan.</p>
        @endforelse
    </div></div>
@endsection
