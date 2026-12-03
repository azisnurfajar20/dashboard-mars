@extends('layouts.base')

@section('title', $heading)
@section('body-page', (string) $status)
@section('assets')
    @vite('resources/metis/scripts/auth.js')
@endsection

@section('body')
    <div class="error-layout">
        <header class="error-topbar d-flex align-items-center justify-content-between">
            <a class="auth-brand" href="{{ url('/') }}">
                @include('partials.brand')
            </a>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-theme-toggle aria-label="Ganti tema">
                <i class="bi bi-sun-fill theme-icon-light" aria-hidden="true"></i>
                <i class="bi bi-moon-fill theme-icon-dark d-none" aria-hidden="true"></i>
            </button>
        </header>

        <main class="error-body">
            <div class="error-inner">
                <p class="error-status">
                    <i class="bi {{ $status >= 500 ? 'bi-exclamation-triangle' : 'bi-exclamation-circle' }}" aria-hidden="true"></i>Error {{ $status }}
                </p>
                <p class="error-code">{{ $status }}</p>
                <h1 class="error-title">{{ $heading }}</h1>
                <p class="error-text">{{ $description }}</p>
                <div class="error-actions">
                    @if ($status >= 500 && request()->isMethod('GET'))
                        <a href="{{ request()->fullUrl() }}" class="btn btn-primary">
                            <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Coba lagi
                        </a>
                    @endif
                    <a href="{{ url('/') }}" class="btn {{ $status >= 500 ? 'btn-outline-secondary' : 'btn-primary' }}">
                        <i class="bi bi-house me-1" aria-hidden="true"></i>Kembali ke halaman utama
                    </a>
                </div>
            </div>
        </main>

        <footer class="error-footer">Hubungi administrator MARS jika kendala berlanjut.</footer>
    </div>
@endsection
