@extends('layouts.admin')
@section('title', $applicant->exists ? 'Edit Pendaftar' : 'Tambah Pendaftar')
@section('content')
    <h1 class="h3 mb-4">@yield('title')</h1>
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ $applicant->exists ? route('admission.applicants.update', $applicant) : route('admission.applicants.store') }}">
            @csrf
            @if ($applicant->exists) @method('PUT') @endif
            @if ($lead->exists && ! $applicant->exists)
                <input type="hidden" name="lead_id" value="{{ $lead->id }}">
                <input type="hidden" name="admission_period_id" value="{{ $lead->admission_period_id }}">
                <p>Lead asal: <strong>{{ $lead->full_name }}</strong> · {{ $lead->period?->name }}</p>
            @endif
            @php
                $fields = [];
                if (! $lead->exists || $applicant->exists) {
                    $fields = [
                        'full_name' => ['label' => 'Nama lengkap', 'value' => $lead->full_name, 'required' => true],
                        'gender' => ['label' => 'Jenis kelamin', 'type' => 'select', 'options' => ['L' => 'Laki-laki', 'P' => 'Perempuan'] + ($lead->gender && !in_array($lead->gender, ['L', 'P'], true) ? [$lead->gender => $lead->gender] : []), 'value' => $lead->gender],
                        'whatsapp' => ['label' => 'WhatsApp', 'type' => 'tel', 'value' => $lead->whatsapp],
                        'email' => ['label' => 'Email', 'type' => 'email', 'value' => $lead->email],
                        'school_id' => ['label' => 'Asal sekolah', 'type' => 'select', 'options' => $schools, 'value' => $lead->school_id],
                        'school_major' => ['label' => 'Jurusan', 'value' => $lead->school_major],
                        'graduation_year' => ['label' => 'Tahun kelulusan', 'type' => 'number', 'value' => $lead->graduation_year],
                        'domicile' => ['label' => 'Kota/Kabupaten', 'value' => $lead->domicile],
                        'province' => ['label' => 'Provinsi', 'value' => $lead->province],
                        'lead_source_id' => ['label' => 'Sumber informasi', 'type' => 'select', 'options' => $sources, 'value' => $lead->lead_source_id],
                    ];
                }
                if (! $applicant->exists) {
                    $fields['program_id'] = ['label' => 'Program pendidikan', 'type' => 'select', 'options' => $programs, 'value' => $lead->program_id, 'required' => true];
                    if (! $lead->exists) {
                        $fields['admission_period_id'] = ['label' => 'Periode penerimaan', 'type' => 'select', 'options' => $periods, 'required' => true];
                    }
                }
                $fields += [
                    'birth_place' => ['label' => 'Tempat lahir', 'value' => $applicant->birth_place],
                    'birth_date' => ['label' => 'Tanggal lahir', 'type' => 'date', 'value' => $applicant->birth_date?->toDateString()],
                    'address' => ['label' => 'Alamat', 'type' => 'textarea', 'class' => 'col-12', 'value' => $applicant->address],
                    'guardian_name' => ['label' => 'Nama orang tua/wali', 'value' => $applicant->guardian_name],
                    'guardian_relation' => ['label' => 'Hubungan wali', 'value' => $applicant->guardian_relation],
                    'guardian_whatsapp' => ['label' => 'WhatsApp wali', 'type' => 'tel', 'value' => $applicant->guardian_whatsapp],
                    'guardian_occupation' => ['label' => 'Pekerjaan wali', 'value' => $applicant->guardian_occupation],
                    'desired_batch' => ['label' => 'Batch yang diminati', 'value' => $applicant->desired_batch],
                    'assigned_user_id' => ['label' => 'PIC pendaftar', 'type' => 'select', 'options' => $assignees, 'value' => $applicant->exists ? $applicant->assigned_user_id : $lead->assigned_user_id],
                    'notes' => ['label' => 'Catatan', 'type' => 'textarea', 'class' => 'col-12', 'value' => $applicant->notes],
                ];
            @endphp
            <div class="row g-3">@include('marketing.partials.fields', ['fields' => $fields])</div>
            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-primary">Simpan</button>
                <a class="btn btn-outline-secondary" href="{{ $applicant->exists ? route('admission.applicants.show', $applicant) : route('admission.applicants.index') }}">Batal</a>
            </div>
        </form>
    </div></div>
@endsection
