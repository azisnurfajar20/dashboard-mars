@extends('layouts.admin')

@section('title', 'Edit Lead')

@section('content')
    <h1 class="mb-2">Edit Lead</h1>
    <p class="mb-4 text-body-secondary">Perbarui data calon mahasiswa dan preferensi kontaknya.</p>

    @include('leads._form', [
        'formAction' => route('leads.update', $lead->id),
        'cancelUrl' => route('leads.show', $lead->id),
    ])
@endsection
