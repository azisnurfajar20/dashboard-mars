@extends('layouts.admin')
@section('title', 'Jadwalkan Interview')
@section('content')
    <h1 class="h3 mb-4">Jadwalkan Interview</h1>
    <div class="card"><div class="card-body">
        @if ($apps->isEmpty())
            <p class="mb-0 text-body-secondary">Verifikasi pendaftar sebelum menjadwalkan interview.</p>
        @else
        <form method="POST" action="{{ route('admission.interviews.store') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="application_ids">Pendaftar</label>
                <select id="application_ids" name="application_ids[]" class="form-select" multiple required aria-describedby="group-help">
                    @foreach ($apps as $app)
                        <option value="{{ $app->id }}" @selected(in_array((string) $app->id, array_map('strval', (array) old('application_ids', [$selected])), true))>
                            {{ $app->registration_number }} · {{ $app->full_name }} · {{ $app->program_name }}
                        </option>
                    @endforeach
                </select>
                <p id="group-help" class="form-text">Pilih satu pendaftar untuk interview individual atau beberapa pendaftar untuk satu sesi kelompok.</p>
                @error('application_ids') <p class="text-danger">{{ $message }}</p> @enderror
                @error('application_ids.*') <p class="text-danger">{{ $message }}</p> @enderror
            </div>
            @include('admission.interviews._schedule')
            <button class="btn btn-primary mt-3">Simpan jadwal</button>
            <a class="btn btn-outline-secondary mt-3" href="{{ route('admission.interviews.index') }}">Batal</a>
        </form>
        @endif
    </div></div>
@endsection
