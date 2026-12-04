@extends('layouts.admin')
@section('title', 'Pengumuman Seleksi')
@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <h1 class="h3 mb-0">{{ $individual ? 'Pengumuman Seleksi Individu' : 'Pengumuman Seleksi Kolektif' }}</h1>
        <div class="d-print-none">
            <a class="btn btn-outline-secondary" href="{{ route('admission.selection.index') }}">Kembali</a>
            @if ($applications->isNotEmpty())
                <a class="btn btn-primary" href="{{ route('admission.selection.announcement', array_filter(['application_id' => request()->query('application_id'), 'format' => 'pdf'])) }}">Unduh PDF</a>
                <a class="btn btn-outline-primary" href="{{ route('admission.selection.announcement', array_filter(['application_id' => request()->query('application_id'), 'format' => 'xlsx'])) }}">Unduh Excel</a>
            @endif
        </div>
    </div>
    <div class="card"><div class="card-body">
        @if ($applications->isEmpty())
            <p class="mb-0 text-body-secondary">Belum ada pengumuman yang dipublikasikan.</p>
        @else
            <div class="table-responsive">
                @include('admission.selection._announcement-table')
            </div>
        @endif
    </div></div>
@endsection
