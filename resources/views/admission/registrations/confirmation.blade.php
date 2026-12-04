@extends('layouts.admin')
@section('title', 'Konfirmasi Registrasi')
@section('content')
    <div class="card"><div class="card-body">
        <h1 class="h3">Konfirmasi Registrasi</h1>
        <p>{{ $lead->full_name }} tercatat sebagai peserta terdaftar pada program {{ $application->program?->name }}.</p>
        <dl class="row g-2">
            <dt class="col-sm-4">Nomor registrasi</dt><dd class="col-sm-8">{{ $registration->registration_number }}</dd>
            <dt class="col-sm-4">Nomor induk</dt><dd class="col-sm-8">{{ $registration->student_number }}</dd>
            <dt class="col-sm-4">Batch</dt><dd class="col-sm-8">{{ $registration->batch?->name }}</dd>
            <dt class="col-sm-4">Tanggal registrasi</dt><dd class="col-sm-8">{{ $registration->registered_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</dd>
        </dl>
    </div></div>
@endsection
