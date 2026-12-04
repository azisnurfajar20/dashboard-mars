@extends('layouts.admin')
@section('title', 'Detail Registrasi')
@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0">Registrasi {{ $registration->registration_number ?? 'REG-'.$registration->id }}</h1>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admission.registrations.index') }}">Kembali</a>
            <a class="btn btn-primary" href="{{ route('admission.registrations.edit', $registration) }}">Edit</a>
        </div>
    </div>
    <div class="card mb-4"><div class="card-body">
        <dl class="row g-2">
            @foreach ([
                'Peserta' => $lead->full_name, 'Nomor pendaftaran' => $application->registration_number,
                'Program' => $application->program?->name, 'Periode' => $application->period?->name, 'Batch' => $registration->batch?->name,
                'Status' => config('mars_registration.statuses.'.$registration->status, $registration->status),
                'Marketing PIC' => $lead->assignedUser?->name,
                'Tanggal registrasi (WIB)' => $registration->registered_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'Batas registrasi' => $registration->deadline?->format('d/m/Y'),
                'Pembayaran terverifikasi' => $paymentVerified,
                'Nomor induk' => $registration->student_number, 'Catatan' => $registration->notes,
            ] as $label => $value)
                <dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8 text-break">{{ $value ?? '—' }}</dd>
            @endforeach
        </dl>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admission.applicants.show', $application) }}">Profil pendaftar dan dokumen</a>
            @if ($invoiceId)
                <a class="btn btn-outline-secondary" href="{{ route('admission.payments.show', $invoiceId) }}">Lihat tagihan</a>
            @else
                @can('mars.admission.finance')
                    @if (\Illuminate\Support\Facades\Route::has('admission.payments.create'))
                        <a class="btn btn-outline-secondary" href="{{ route('admission.payments.create', ['registration_id' => $registration->id]) }}">Buat tagihan</a>
                    @endif
                @endcan
            @endif
            @if ($registration->status === 'registered')
                <a class="btn btn-outline-secondary" href="{{ route('admission.registrations.confirmation', $registration) }}">Konfirmasi registrasi</a>
            @endif
            @if ($whatsapp)
                <a class="btn btn-outline-secondary" href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Halo, kami menghubungi Anda terkait proses registrasi ulang. Silakan konfirmasi kesediaan Anda.') }}" target="_blank" rel="noopener noreferrer">Pengingat WhatsApp</a>
            @endif
        </div>
    </div></div>
    <div class="card"><div class="card-body">
        <h2 class="h5">Riwayat registrasi</h2>
        @forelse ($history as $entry)
            @php($metadata = json_decode($entry->metadata ?? '{}', true))
            <p class="mb-2">{{ \Carbon\CarbonImmutable::parse($entry->occurred_at, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB ·
                {{ config('mars_registration.statuses.'.($metadata['after'] ?? ''), 'Registrasi dibuka') }}
                @if (!empty($metadata['reason'])) · {{ $metadata['reason'] }} @endif
            </p>
        @empty
            <p class="text-body-secondary mb-0">Belum ada riwayat.</p>
        @endforelse
        {{ $history->links('leads._pagination') }}
    </div></div>
@endsection
