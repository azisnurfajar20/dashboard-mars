@extends('layouts.admin')

@section('title', 'Dasbor')

@section('content')
    <h1 class="mb-5">Dasbor</h1>

    <section class="card mars-welcome" aria-labelledby="dashboard-welcome">
        <div class="card-body p-5">
            <h2 class="h4 card-title" id="dashboard-welcome">Selamat datang, {{ auth()->user()->name }}</h2>
            <p class="card-text text-body-secondary">Anda telah masuk ke ruang kerja MARS.</p>
        </div>
    </section>
@endsection
