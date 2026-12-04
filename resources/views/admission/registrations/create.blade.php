@extends('layouts.admin')
@section('title', 'Buka Registrasi')
@section('content')
    <h1 class="h3 mb-4">Buka Registrasi</h1>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('admission.registrations.store') }}">
            @csrf
            @error('status')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            <div class="row g-3">
                @include('marketing.partials.fields', ['fields' => [
                    'application_id' => ['label' => 'Pendaftar yang lolos', 'type' => 'select', 'options' => $candidates->mapWithKeys(fn ($item) => [$item->id => ($item->lead?->full_name ?? 'Lead diarsipkan').' (#'.$item->id.')']), 'required' => true, 'value' => $selected],
                    'deadline' => ['label' => 'Batas registrasi', 'type' => 'date'],
                ]])
            </div>
            @if ($candidates->isEmpty())
                <p class="text-body-secondary mt-3">Belum ada calon registrasi. Periksa Hasil Seleksi.</p>
            @endif
            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-primary" @disabled($candidates->isEmpty())>Buka registrasi</button>
                <a class="btn btn-outline-secondary" href="{{ route('admission.registrations.index') }}">Kembali</a>
            </div>
        </form>
    </div></div>
@endsection
