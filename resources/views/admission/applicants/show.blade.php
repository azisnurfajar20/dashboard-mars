@extends('layouts.admin')
@section('title', 'Detail Pendaftar')
@section('content')
    @php
        $lead = $applicant->lead;
        $reviewStates = \App\Services\AdmissionApplicantWorkflow::VERIFICATION_STATES;
        $canReview = ! $applicant->archived_at && in_array($applicant->status, $reviewStates, true);
        $canReviewFiles = $canReview && $applicant->status !== 'verified';
        $kinds = config('admission-applicants.document_kinds');
        $requirements = $applicant->documentRequirements();
        $verifiedKinds = $applicant->documents->where('status', 'verified')->pluck('kind')->unique()->all();
        $identity = [
            'Status' => \App\Models\Application::STATUSES[$applicant->status] ?? $applicant->status,
            'Program' => $applicant->program?->name, 'Periode' => $applicant->period?->name,
            'Tanggal daftar (WIB)' => $applicant->submitted_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'Batch yang diminati' => $applicant->desired_batch, 'PIC pendaftar' => $applicant->assignee?->name,
            'Marketing PIC' => $lead?->assignedUser?->name, 'Sumber informasi' => $lead?->source?->name,
            'Jenis kelamin' => $lead?->gender, 'WhatsApp' => $lead?->whatsapp, 'Email' => $lead?->email,
            'Tempat lahir' => $applicant->birth_place, 'Tanggal lahir' => $applicant->birth_date?->format('d/m/Y'),
            'Alamat' => $applicant->address, 'Kota/Kabupaten' => $lead?->domicile, 'Provinsi' => $lead?->province,
            'Asal sekolah' => $lead?->school?->name, 'Jurusan' => $lead?->school_major, 'Tahun kelulusan' => $lead?->graduation_year,
            'Orang tua/wali' => $applicant->guardian_name, 'Hubungan wali' => $applicant->guardian_relation,
            'WhatsApp wali' => $applicant->guardian_whatsapp, 'Pekerjaan wali' => $applicant->guardian_occupation, 'Catatan' => $applicant->notes,
        ];
    @endphp
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h3 mb-0 text-break">{{ $lead?->full_name }}</h1>
            <p class="text-body-secondary mb-0">{{ $applicant->registration_number }} @if ($applicant->archived_at) · Diarsipkan @endif</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admission.applicants.index') }}">Kembali</a>
            @if (! $applicant->archived_at)
                <a class="btn btn-outline-primary" href="{{ route('admission.applicants.edit', $applicant) }}">Edit</a>
            @endif
            @if ($lead?->whatsappUrl())
                <a class="btn btn-outline-success" href="{{ $lead->whatsappUrl() }}" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a>
            @endif
            @can('mars.leads')
                @if ($lead && ! $lead->trashed() && app(\App\Policies\MarsAccess::class)->leads(auth()->user())->whereKey($lead->id)->exists())
                    <a class="btn btn-outline-secondary" href="{{ route('leads.show', $lead) }}">Lead asal</a>
                    @if ($lead->do_not_contact_at === null && Route::has('marketing.followups.create'))
                        <a class="btn btn-outline-primary" href="{{ route('marketing.followups.create', ['lead_id' => $lead->id]) }}">Jadwalkan follow-up</a>
                    @endif
                @endif
            @endcan
            @if (! $applicant->archived_at && in_array($applicant->status, ['verified', 'interview_scheduled'], true) && Route::has('admission.interviews.create'))
                <a class="btn btn-primary" href="{{ route('admission.interviews.create', ['application_id' => $applicant->id]) }}">Jadwalkan interview</a>
            @endif
            @if (in_array($applicant->status, ['selection_process', 'accepted', 'rejected', 'registered'], true) && Route::has('admission.selection.show'))
                <a class="btn btn-outline-primary" href="{{ route('admission.selection.show', $applicant) }}">Lihat seleksi</a>
            @endif
            @if (! $applicant->archived_at && $applicant->status === 'accepted' && ! $registration && Route::has('admission.registrations.create'))
                <a class="btn btn-primary" href="{{ route('admission.registrations.create', ['application_id' => $applicant->id]) }}">Mulai registrasi</a>
            @elseif ($registration && Route::has('admission.registrations.show'))
                <a class="btn btn-outline-primary" href="{{ route('admission.registrations.show', $registration->id) }}">Lihat registrasi</a>
            @endif
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="card mb-4">
        <div class="card-header"><h2 class="h5 mb-0">Data pendaftar</h2></div>
        <div class="card-body"><dl class="row g-3">
            @foreach ($identity as $label => $value)
                <div class="col-sm-6 col-xl-4 text-break"><dt>{{ $label }}</dt><dd class="mb-0">{{ $value ?? '—' }}</dd></div>
            @endforeach
        </dl></div>
        @if ($canReview)
            <div class="card-footer">
                <form method="POST" action="{{ route('admission.applicants.review', $applicant) }}" class="d-flex flex-wrap gap-2">
                    @csrf @method('PATCH')
                    @if ($applicant->status === 'submitted')
                        <button name="action" value="review" class="btn btn-outline-primary">Mulai peninjauan</button>
                    @endif
                    @if ($applicant->status !== 'verified')
                        <button name="action" value="verify" class="btn btn-primary">Periksa kelengkapan</button>
                    @endif
                    <button name="action" value="withdraw" class="btn btn-outline-danger">Tandai mengundurkan diri</button>
                </form>
            </div>
        @endif
    </div>
    <div class="card mb-4">
        <div class="card-header"><h2 class="h5 mb-0">Dokumen privat</h2></div>
        <div class="card-body">
            <ul>
                @foreach ($requirements as $kind)
                    <li>{{ $kinds[$kind] ?? $kind }} · {{ in_array($kind, $verifiedKinds, true) ? 'Terverifikasi' : 'Belum terverifikasi' }}</li>
                @endforeach
            </ul>
            @if ($canReviewFiles)
                <form method="POST" enctype="multipart/form-data" action="{{ route('admission.applicants.documents.store', $applicant) }}" class="row g-3 align-items-end mb-3">
                    @csrf
                    @include('marketing.partials.fields', ['fields' => [
                        'kind' => ['label' => 'Jenis', 'type' => 'select', 'options' => $kinds, 'required' => true],
                        'document' => ['label' => 'Dokumen PDF atau gambar (maks. 5 MB)', 'type' => 'file', 'required' => true],
                    ]])
                    <div class="col-auto"><button class="btn btn-primary">Unggah</button></div>
                </form>
            @endif
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th scope="col">Jenis</th><th scope="col">Status</th><th scope="col">Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($applicant->documents as $file)
                        <tr>
                            <td>{{ $kinds[$file->kind] ?? $file->kind }}</td>
                            <td>{{ ['pending' => 'Menunggu', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak'][$file->status] ?? $file->status }}</td>
                            <td>
                                @if (str_starts_with($file->private_path, 'admission-documents/'))
                                    <a class="btn btn-outline-secondary btn-sm mb-2" href="{{ route('admission.applicants.documents.download', [$applicant, $file]) }}">Unduh</a>
                                @endif
                                @if ($canReviewFiles)
                                    <form method="POST" action="{{ route('admission.applicants.documents.verify', [$applicant, $file]) }}" class="d-flex gap-2 flex-wrap">
                                        @csrf @method('PATCH')
                                        <input class="form-control form-control-sm" aria-label="Catatan dokumen {{ $file->id }}" type="text" name="notes" placeholder="Alasan jika ditolak" value="{{ $file->notes }}">
                                        <button class="btn btn-sm btn-outline-primary" name="status" value="verified">Verifikasi</button>
                                        <button class="btn btn-sm btn-outline-danger" name="status" value="rejected">Tolak</button>
                                    </form>
                                @elseif ($file->notes)
                                    <p class="small text-body-secondary mb-0">{{ $file->notes }}</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-body-secondary">Belum ada dokumen.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </div>
    </div>
    <div class="row g-3">
        <section class="col-lg-6"><div class="card h-100"><div class="card-body">
            <h2 class="h5">Riwayat interview</h2>
            @forelse ($interviews as $interview)
                <p>{{ $interview->status }} · {{ $interview->starts_at ? \Carbon\CarbonImmutable::parse($interview->starts_at, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') : 'Belum dijadwalkan' }}
                    @if (Route::has('admission.interviews.show')) <a href="{{ route('admission.interviews.show', $interview->id) }}">Detail interview</a> @endif
                </p>
            @empty
                <p class="text-body-secondary">Belum ada interview.</p>
            @endforelse
            <h2 class="h5">Riwayat komunikasi lead</h2>
            @forelse ($communication as $activity)
                <p class="small">{{ \Carbon\CarbonImmutable::parse($activity->occurred_at, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} · {{ $activity->notes ?: str($activity->type)->headline() }}</p>
            @empty
                <p class="text-body-secondary">Belum ada komunikasi.</p>
            @endforelse
        </div></div></section>
        <section class="col-lg-6"><div class="card h-100"><div class="card-body">
            <h2 class="h5">Timeline pendaftaran</h2>
            @forelse ($timeline as $entry)
                @php($metadata = json_decode($entry->metadata ?? '{}', true) ?: [])
                <p class="small">
                    {{ \Carbon\CarbonImmutable::parse($entry->occurred_at, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} ·
                    {{ str($entry->action)->afterLast('.')->headline() }}
                    @if (isset($metadata['from'], $metadata['to']))
                        · {{ \App\Models\Application::STATUSES[$metadata['from']] ?? $metadata['from'] }} → {{ \App\Models\Application::STATUSES[$metadata['to']] ?? $metadata['to'] }}
                    @endif
                </p>
            @empty
                <p class="text-body-secondary">Belum ada perubahan pendaftaran.</p>
            @endforelse
        </div></div></section>
    </div>
    @if (! $applicant->archived_at && ! $registration && $interviews->isEmpty() && in_array($applicant->status, ['submitted', 'under_verification', 'incomplete_documents', 'verified', 'withdrawn'], true))
        <form class="mt-4" method="POST" action="{{ route('admission.applicants.destroy', $applicant) }}">
            @csrf @method('DELETE')
            <button class="btn btn-outline-danger">Arsipkan</button>
        </form>
    @endif
@endsection
