@extends('layouts.base')

@section('body-page', 'login')

@section('assets')
    @vite('resources/metis/scripts/auth.js')
    @vite('resources/css/auth-intro.scss')
@endsection

@section('body')
    <div class="login-intro" data-login-intro aria-hidden="true">
        <span class="login-intro-mark">
            <img class="login-intro-logo" src="{{ asset('images/mars-intro-logo-trim.png') }}?v=20261210" alt="">
        </span>
    </div>
    <div class="auth-layout">
        <main class="auth-main">
            <div class="auth-topbar">
                <a class="auth-brand" href="{{ route('login') }}">
                    @include('partials.brand')
                </a>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-theme-toggle aria-label="Ganti tema">
                    <i class="bi bi-sun-fill theme-icon-light" aria-hidden="true"></i>
                    <i class="bi bi-moon-fill theme-icon-dark d-none" aria-hidden="true"></i>
                </button>
            </div>

            <div class="auth-body" x-data="loginForm()">
                @yield('content')
            </div>

            <p class="auth-legal">Akses terbatas untuk pengguna yang memiliki akun MARS.</p>
        </main>

        <aside class="auth-aside" aria-labelledby="auth-hero-heading">
            <img class="auth-aside-image" src="{{ asset('images/img-login.jpg') }}" alt="">
            <div class="auth-aside-shade" aria-hidden="true"></div>
            <div class="auth-aside-content">
                <p class="auth-hero-eyebrow"><span class="auth-hero-mark" aria-hidden="true"></span>MARS — Marketing &amp; Admission Management System</p>
                <h2 class="auth-hero-title" id="auth-hero-heading">
                    <span>Satu sistem.</span>
                    <span>Lebih banyak <em>peluang.</em></span>
                    <span>Lebih jauh melangkah.</span>
                </h2>
                <p class="auth-hero-description">Menghubungkan setiap proses marketing, penerimaan, dan monitoring dalam satu ruang kerja yang terintegrasi.</p>
            </div>
            <div class="auth-hero-footer"><span aria-hidden="true"></span><p>Connected. Efficient. Integrated.</p></div>
        </aside>
    </div>
@endsection
