@extends('layouts.admin')
@section('title', 'Detail Seleksi')
@section('content')
    @php
        $latest = $decisions->first();
        $canDraft = !$registration && in_array($entry->status, ['verified', 'interview_scheduled', 'selection_process', 'accepted', 'rejected'], true) && $interviews->contains('status', 'completed');
        $eligible = $approved && ($approved->outcome === 'accepted' || ($approved->outcome === 'conditionally_accepted' && $approved->conditions_verified_at));
        $announcement = $approved?->published_at && ! $entry->do_not_contact_at
            ? \App\Support\WhatsApp::url($entry->whatsapp, 'Halo '.$entry->full_name.', hasil seleksi Anda untuk '.$entry->program_name.': '.(\App\Models\SelectionDecision::OUTCOMES[$approved->outcome] ?? $approved->outcome).'. Silakan hubungi tim penerimaan untuk informasi lebih lanjut.') : null;
    @endphp
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <h1 class="h3 mb-0 text-break">{{ $entry->full_name }}</h1>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-outline-secondary" href="{{ route('admission.applicants.show', $entry->id) }}">Detail pendaftar</a>
            @if ($eligible && !$registration)
                <a class="btn btn-primary" href="{{ route('admission.registrations.create', ['application_id' => $entry->id]) }}">Lanjut registrasi</a>
            @endif
        </div>
    </div>
    <div class="row g-3 mb-4">
        <section class="col-lg-6"><div class="card h-100"><div class="card-body">
            <h2 class="h5">Pendaftar dan dokumen</h2>
            <p>{{ $entry->registration_number }} · {{ $entry->school_name ?? 'Sekolah belum dicatat' }} · {{ $entry->program_name }}</p>
            <ul class="mb-0">
                @forelse ($documents as $document)
                    <li>{{ $document->kind }} · {{ $document->status }}</li>
                @empty
                    <li>Belum ada dokumen.</li>
                @endforelse
            </ul>
        </div></div></section>
        <section class="col-lg-6"><div class="card h-100"><div class="card-body">
            <h2 class="h5">Riwayat interview</h2>
            @forelse ($interviews as $interview)
                <div class="border-bottom py-2">
                    <a href="{{ route('admission.interviews.show', $interview) }}">{{ $interview->starts_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Jadwal belum diisi' }}</a>
                    · {{ \App\Models\AdmissionInterview::STATUSES[$interview->status] ?? $interview->status }}
                    @if ($interview->score !== null) · Nilai {{ $interview->score }} @endif
                    @if ($interview->recommendation) · {{ \App\Models\AdmissionInterview::RECOMMENDATIONS[$interview->recommendation] ?? $interview->recommendation }} @endif
                    @if ($interview->notes) <p class="mb-0 text-break">{{ $interview->notes }}</p> @endif
                </div>
            @empty
                <p class="mb-0">Belum ada interview.</p>
            @endforelse
        </div></div></section>
    </div>

    @if ($canDraft)
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Draft keputusan</h2>
            <form method="POST" action="{{ route('admission.selection.draft') }}">
                @csrf <input type="hidden" name="application_ids[]" value="{{ $entry->id }}">
                <div class="row g-3">@include('admission.selection._decision-fields')</div>
                @error('application_ids') <p class="text-danger">{{ $message }}</p> @enderror
                <button class="btn btn-primary mt-3">Simpan draft</button>
            </form>
            @can('mars.admission.decide')
                @if ($latest?->workflow_state === 'draft' && $latest->outcome !== 'pending')
                    <form class="mt-3" method="POST" action="{{ route('admission.selection.approve') }}">
                        @csrf <input type="hidden" name="decision_ids[]" value="{{ $latest->id }}">
                        @error('decision_ids') <p class="text-danger">{{ $message }}</p> @enderror
                        <button class="btn btn-outline-primary">Setujui draft terbaru</button>
                    </form>
                @endif
            @endcan
        </div></div>
    @endif

    @if ($approved?->approved_at)
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Pengumuman</h2>
            <p>{{ \App\Models\SelectionDecision::OUTCOMES[$approved->outcome] ?? $approved->outcome }} · {{ $approved->published_at ? 'Dipublikasikan' : 'Disetujui, menunggu publikasi' }}</p>
            @if ($approved->published_at)
                <a class="btn btn-outline-primary" href="{{ route('admission.selection.announcement', ['application_id' => $entry->id]) }}">Lihat pengumuman untuk dicetak</a>
                @if ($announcement)
                    <a class="btn btn-outline-primary" href="{{ $announcement }}" rel="noopener noreferrer">Buka WhatsApp</a>

                @endif
                @unless ($entry->do_not_contact_at)
                    <a class="btn btn-outline-secondary" href="{{ route('admission.selection.message', $approved) }}">Pilih template pesan</a>
                @endunless
            @endif
            @can('mars.admission.decide')
                @unless ($approved->published_at)
                    <form method="POST" action="{{ route('admission.selection.publish', $approved) }}" class="mb-3">
                        @csrf
                        <div class="alert alert-secondary">
                            <strong>Pratinjau</strong><br>
                            Nomor pendaftaran {{ $entry->registration_number }} · {{ $entry->program_name }} · {{ \App\Models\SelectionDecision::OUTCOMES[$approved->outcome] ?? $approved->outcome }}
                        </div>
                        <div class="row g-2">@include('marketing.partials.fields', ['fields' => ['announcement_number' => ['label' => 'Nomor surat']]])</div>
                        <div class="form-check mt-2">
                            <input id="confirm-publish" name="confirm_publish" value="1" type="checkbox" class="form-check-input" required>
                            <label class="form-check-label" for="confirm-publish">Saya mengonfirmasi publikasi ini</label>
                        </div>
                        @error('confirm_publish') <p class="text-danger">{{ $message }}</p> @enderror
                        <button class="btn btn-primary mt-2">Publikasikan</button>
                    </form>
                @endunless
                @if ($approved->outcome === 'conditionally_accepted' && !$approved->conditions_verified_at)
                    <form method="POST" action="{{ route('admission.selection.conditions', $approved) }}" class="border-top pt-3">
                        @csrf
                        <p class="text-break">{{ $approved->conditions }}</p>
                        <div class="row">@include('marketing.partials.fields', ['fields' => ['verification_note' => ['label' => 'Catatan verifikasi persyaratan', 'type' => 'textarea', 'required' => true]]])</div>
                        <button class="btn btn-outline-primary mt-2">Verifikasi persyaratan</button>
                    </form>
                @endif
            @endcan
        </div></div>
    @endif

    <div class="card"><div class="card-body">
        <h2 class="h5">Riwayat hasil seleksi</h2>
        @forelse ($decisions as $decision)
            <div class="border-bottom py-2">
                {{ $decision->decided_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB · {{ \App\Models\SelectionDecision::OUTCOMES[$decision->outcome] ?? $decision->outcome }} · {{ $decision->workflow_state ?? 'Keputusan lama' }}
                @if ($decision->conditions) <div class="text-break">Persyaratan: {{ $decision->conditions }}</div> @endif
                @if ($decision->notes) <div class="text-break">Catatan: {{ $decision->notes }}</div> @endif
            </div>
        @empty
            <p class="mb-0 text-body-secondary">Belum ada keputusan.</p>
        @endforelse
    </div></div>
@endsection
