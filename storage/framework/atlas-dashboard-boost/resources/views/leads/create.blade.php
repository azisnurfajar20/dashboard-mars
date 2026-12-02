@extends('layouts.admin')

@section('title', 'Tambah Lead')

@section('content')
    <h1 class="mb-2">Tambah Lead</h1>
    <p class="mb-4 text-body-secondary">Catat calon mahasiswa untuk ditindaklanjuti oleh tim pemasaran.</p>

    @include('leads._form', [
        'formAction' => route('leads.store'),
        'cancelUrl' => route('leads.index'),
        'lead' => null,
    ])
@endsection
