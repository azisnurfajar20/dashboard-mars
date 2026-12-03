@extends('layouts.base')

@section('body-page', 'login')

@section('assets')
    @vite('resources/metis/scripts/auth.js')
@endsection

@section('body')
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

        <aside class="auth-aside" aria-label="Tentang MARS">
            <div class="auth-aside-inner">
                <p class="auth-quote">Ruang kerja rekrutmen MARS</p>
                <ul class="auth-points">
                    <li><i class="bi bi-check" aria-hidden="true"></i><span>Kelola data calon mahasiswa di Daftar Lead.</span></li>
                    <li><i class="bi bi-check" aria-hidden="true"></i><span>Pantau tugas tindak lanjut di Pusat Tindakan.</span></li>
                </ul>
            </div>
        </aside>
    </div>
@endsection
