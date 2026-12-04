@extends('layouts.admin')

@section('title', 'Detail Lead')

@section('content')
    @php
        $leadDetails = [
            'Periode penerimaan' => $lead->period?->name,
            'Program studi' => $lead->program?->name,
            'Sekolah asal' => $lead->school?->name,
            'Jurusan di sekolah' => $lead->school_major,
            'Tahun kelulusan' => $lead->graduation_year,
            'Tahap pipeline' => $stages[$lead->pipelineStage()] ?? $lead->status,
            'Sumber lead' => $lead->source?->name,
            'Prioritas' => ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'][$lead->priority] ?? null,
            'Penanggung jawab' => $lead->assignedUser?->name,
        ];
        $contactDetails = [
            'Nomor WhatsApp' => $lead->whatsapp,
            'Email' => $lead->email,
            'Kota/Kabupaten' => $lead->domicile,
            'Provinsi' => $lead->province,
        ];
        $activityLabels = [
            'lead_created' => 'Lead dibuat',
            'application_submitted' => 'Pendaftaran dibuat',
            'contact_opted_out' => 'Kontak dinonaktifkan',
            'contact_opted_in' => 'Kontak diaktifkan kembali',
            'task_completed' => 'Tugas diselesaikan',
            'lead_updated' => 'Informasi lead diperbarui',
            'lead_stage_changed' => 'Tahap pipeline diubah',
            'lead_assigned' => 'PIC lead diubah',
            'follow_up_scheduled' => 'Follow-up dijadwalkan',
            'follow_up_updated' => 'Follow-up diperbarui',
            'follow_up_rescheduled' => 'Jadwal follow-up diubah',
            'follow_up_completed' => 'Follow-up diselesaikan',
            'follow_up_cancelled' => 'Follow-up dibatalkan',
        ];
    @endphp

    <div class="d-flex justify-content-between flex-wrap align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0 text-break">{{ $lead->full_name }}</h1>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('leads.index') }}"><i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Daftar Lead</a>
            @if ($lead->do_not_contact_at === null)
                <a class="btn btn-outline-primary" href="{{ route('marketing.followups.create', ['lead_id' => $lead->id]) }}">Jadwalkan follow-up</a>
                <a class="btn btn-outline-primary" href="{{ route('marketing.templates.index', ['lead_id' => $lead->id]) }}">Pilih template pesan</a>
                @if ($lead->whatsappUrl())
                    <a class="btn btn-outline-success" href="{{ $lead->whatsappUrl() }}" target="_blank" rel="noopener noreferrer">
                        <i class="bi bi-whatsapp me-1" aria-hidden="true"></i>WhatsApp
                    </a>
                @endif
            @endif
            @if (Route::has('admission.applicants.convert'))
                @can('mars.admission')
                    <a class="btn btn-outline-primary" href="{{ route('admission.applicants.create', ['lead_id' => $lead->id]) }}">Buat Pendaftaran</a>
                @else
                    @if ($lead->program?->is_active)
                        <form method="POST" action="{{ route('admission.applicants.convert', $lead) }}">
                            @csrf
                            <input type="hidden" name="program_id" value="{{ $lead->program_id }}">
                            <button class="btn btn-outline-primary">Konversi ke Pendaftar</button>
                        </form>
                    @endif
                @endcan
            @endif
            <a class="btn btn-primary" href="{{ route('leads.edit', $lead->id) }}">Edit lead</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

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

    <section class="card mb-4" aria-labelledby="lead-followup-data">
        <div class="card-header">
            <h2 class="h5 card-title mb-0" id="lead-followup-data">Tindak lanjut</h2>
        </div>
        <div class="card-body">
            <dl class="row g-3 mb-0">
                <div class="col-md-6">
                    <dt>Kontak terakhir</dt>
                    <dd class="mb-0">@include('leads._time', ['date' => $lead->last_contact_at])</dd>
                </div>
                <div class="col-md-6">
                    <dt>Jadwal follow-up berikutnya</dt>
                    <dd class="mb-0">@include('leads._time', ['date' => $lead->next_follow_up_at])</dd>
                </div>
                @if (filled($lead->marketing_notes))
                    <div class="col-12">
                        <dt>Catatan Marketing</dt>
                        <dd class="mb-0 text-break">{!! nl2br(e($lead->marketing_notes)) !!}</dd>
                    </div>
                @endif
            </dl>
        </div>
    </section>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <section class="card h-100" aria-labelledby="lead-stage-heading">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0" id="lead-stage-heading">Ubah tahap</h2>
                </div>
                <div class="card-body">
                    @include('marketing.pipeline._stage-form')
                </div>
            </section>
        </div>
        @if ($pics->isNotEmpty())
            <div class="col-lg-6">
                <section class="card h-100" aria-labelledby="lead-assignment-heading">
                    <div class="card-header">
                        <h2 class="h5 card-title mb-0" id="lead-assignment-heading">Tetapkan PIC Marketing</h2>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('marketing.pipeline.assign', $lead->id) }}">
                            @csrf
                            @method('PATCH')
                            <div class="mb-3">
                                <label class="form-label" for="assigned-user">PIC Marketing</label>
                                <select class="form-select" name="assigned_user_id" id="assigned-user" required>
                                    <option value="">Pilih PIC Marketing</option>
                                    @foreach ($pics as $pic)
                                        <option value="{{ $pic->id }}" @selected($lead->assigned_user_id === $pic->id)>{{ $pic->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button class="btn btn-sm btn-primary" type="submit">Simpan PIC</button>
                        </form>
                    </div>
                </section>
            </div>
        @endif
    </div>

    <section class="card mb-4" aria-labelledby="lead-activity">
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
                            <p class="mb-0">{!! nl2br(e($activity->notes)) !!}</p>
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

    <section class="card mb-4" aria-labelledby="lead-stage-history">
        <div class="card-header">
            <h2 class="h5 card-title mb-0" id="lead-stage-history">Riwayat perubahan tahap</h2>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Tahap asal</th>
                            <th scope="col">Tahap tujuan</th>
                            <th scope="col">Petugas</th>
                            <th scope="col">Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($statusHistory as $change)
                            <tr>
                                <td>@include('leads._time', ['date' => \Illuminate\Support\Carbon::parse($change->changed_at)])</td>
                                <td>{{ $stages[$change->from_status] ?? $change->from_status ?? '—' }}</td>
                                <td>{{ $stages[$change->to_status] ?? $change->to_status }}</td>
                                <td>{{ $change->actor ?? '—' }}</td>
                                <td>{{ $change->reason ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-3 text-body-secondary">Belum ada perubahan yang tercatat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($statusHistory->hasPages() || ! $statusHistory->onFirstPage())
                {{ $statusHistory->links('leads._pagination') }}
            @endif
        </div>
    </section>

    <details class="card">
        <summary class="card-header text-danger">Arsipkan lead</summary>
        <div class="card-body">
            <p>Lead akan dikeluarkan dari Pipeline dan semua tindak lanjut yang masih terbuka akan dibatalkan.</p>
            <form method="POST" action="{{ route('marketing.pipeline.destroy', $lead->id) }}">
                @csrf
                @method('DELETE')
                <button class="btn btn-outline-danger" type="submit">Konfirmasi arsipkan</button>
            </form>
        </div>
    </details>
@endsection
