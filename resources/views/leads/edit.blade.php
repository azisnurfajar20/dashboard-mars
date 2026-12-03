@extends('layouts.admin')

@section('title', 'Edit Lead')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Edit Lead</h1>
            <p class="text-muted mb-0">Perbarui data calon mahasiswa dan preferensi kontaknya.</p>
        </div>
    </div>

    @include('leads._form', [
        'formAction' => route('leads.update', $lead->id),
        'cancelUrl' => route('leads.show', $lead->id),
    ])
@endsection
