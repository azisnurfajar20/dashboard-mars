@extends('layouts.admin')
@section('title', 'Edit Registrasi')
@section('content')
    <h1 class="h3 mb-4">Edit Registrasi</h1>
    <div class="card mb-4"><div class="card-body">
        <p class="fw-semibold">{{ $lead->full_name }} · {{ $application->program?->name }}</p>
        <form method="POST" action="{{ route('admission.registrations.update', $registration) }}">
            @csrf @method('PUT')
            <div class="row g-3">
                @include('marketing.partials.fields', ['fields' => [
                    'status' => ['label' => 'Status', 'type' => 'select', 'options' => $statuses, 'value' => $registration->status, 'required' => true],
                    'deadline' => ['label' => 'Batas registrasi', 'type' => 'date', 'value' => $registration->deadline?->toDateString()],
                    'admission_batch_id' => ['label' => 'Batch', 'type' => 'select', 'options' => $batches, 'value' => $registration->admission_batch_id],
                    'reason' => ['label' => 'Alasan penundaan, pengunduran diri, atau pembatalan'],
                    'notes' => ['label' => 'Catatan', 'type' => 'textarea', 'class' => 'col-12', 'value' => $registration->notes],
                ]])
            </div>
            <fieldset class="mt-4" @disabled($registration->status === 'registered')>
                <legend class="h5">Checklist registrasi</legend>
                @foreach (config('mars_registration.checklist') as $key => $label)
                    <div class="form-check">
                        <input class="form-check-input" id="check-{{ $key }}" name="checklist[]" value="{{ $key }}"
                               type="checkbox" @checked(in_array($key, (array) old('checklist', $registration->checklist ?? []), true))>
                        <label class="form-check-label" for="check-{{ $key }}">{{ $label }}{{ in_array($key, $policy['required'], true) ? ' (wajib)' : '' }}</label>
                    </div>
                @endforeach
                @error('checklist')<p class="text-danger mb-0">{{ $message }}</p>@enderror
            </fieldset>
            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-primary">Simpan</button>
                <a class="btn btn-outline-secondary" href="{{ route('admission.registrations.show', $registration) }}">Kembali</a>
            </div>
        </form>
    </div></div>
    @can('mars.admission.decide')
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Tambah batch untuk program dan periode ini</h2>
            <form method="POST" class="row g-3 align-items-end" action="{{ route('admission.registrations.batches.store') }}">
                @csrf
                <input type="hidden" name="program_id" value="{{ $application->program_id }}">
                <input type="hidden" name="admission_period_id" value="{{ $application->admission_period_id }}">
                @include('marketing.partials.fields', ['fields' => [
                    'name' => ['label' => 'Nama batch', 'required' => true],
                    'capacity' => ['label' => 'Kapasitas', 'type' => 'number', 'class' => 'col-md-4'],
                ]])
                <div class="col-auto"><button class="btn btn-outline-primary">Tambah batch</button></div>
            </form>
        </div></div>
        <div class="card"><div class="card-body">
            <h2 class="h5">Kebijakan registrasi {{ $application->program?->name }}</h2>
            <form method="POST" action="{{ route('admission.registrations.policy.store') }}">
                @csrf
                <input type="hidden" name="program_id" value="{{ $application->program_id }}">
                <fieldset class="mb-3">
                    <legend class="h6">Persyaratan tambahan program</legend>
                    @foreach (array_diff_key(config('mars_registration.checklist'), array_flip(config('mars_registration.required'))) as $key => $label)
                        <div class="form-check">
                            <input class="form-check-input" id="policy-{{ $key }}" name="required[]" value="{{ $key }}" type="checkbox"
                                   @checked(in_array($key, (array) old('required', $policy['required']), true))>
                            <label class="form-check-label" for="policy-{{ $key }}">{{ $label }}</label>
                        </div>
                    @endforeach
                    @error('required')<p class="text-danger">{{ $message }}</p>@enderror
                    @error('required.*')<p class="text-danger">{{ $message }}</p>@enderror
                </fieldset>
                <div class="row g-3 align-items-end">
                    @include('marketing.partials.fields', ['fields' => [
                        'initial_payment' => ['label' => 'Pembayaran awal minimum (rupiah)', 'type' => 'number', 'required' => true, 'value' => intdiv($policy['minimum_cents'], 100)],
                    ]])
                    <div class="col-auto"><button class="btn btn-outline-primary">Simpan kebijakan</button></div>
                </div>
            </form>
        </div></div>
    @endcan
@endsection
