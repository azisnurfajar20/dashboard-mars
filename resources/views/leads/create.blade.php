@extends('layouts.admin')

@section('title', 'Tambah Lead')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Tambah Lead</h1>
            <p class="text-muted mb-0">Catat calon mahasiswa untuk ditindaklanjuti oleh tim pemasaran.</p>
        </div>
    </div>

    @include('leads._form', [
        'formAction' => route('leads.store'),
        'cancelUrl' => route('leads.index'),
        'lead' => null,
    ])
@endsection
