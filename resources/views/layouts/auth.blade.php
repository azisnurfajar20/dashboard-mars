@extends('layouts.base')

@section('body')
    <div class="auth-layout">
        <main class="auth-main">
            <div class="auth-topbar">
                <a class="auth-brand" href="{{ route('login') }}">
                    @include('partials.brand')
                </a>
                @include('partials.theme-toggle')
            </div>

            <div class="auth-body">
                @include('partials.flash')
                @yield('content')
            </div>
            <p class="auth-legal">Akses terbatas untuk pengguna yang memiliki akun MARS.</p>
        </main>

        <aside class="auth-aside" aria-label="Tentang MARS">
            <div class="auth-aside-inner">
                <p class="auth-quote">Ruang kerja rekrutmen MARS</p>
                <ul class="auth-points">
                    <li><i class="bi bi-check-lg" aria-hidden="true"></i><span>Kelola data calon mahasiswa di Daftar Lead.</span></li>
                    <li><i class="bi bi-check-lg" aria-hidden="true"></i><span>Pantau tugas tindak lanjut di Pusat Tindakan.</span></li>
                </ul>
            </div>
        </aside>
    </div>
@endsection
