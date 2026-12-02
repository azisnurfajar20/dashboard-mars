@extends('layouts.base')

@section('body')
    <div class="auth-layout">
        <main class="auth-main">
            <div class="auth-topbar">
                <a class="auth-brand" href="{{ route('login') }}">
                    @include('partials.brand')
                </a>
            </div>

            <div class="auth-body">
                @include('partials.flash')
                @yield('content')
            </div>
        </main>

        <aside class="auth-aside" aria-label="Tentang MARS">
            <div class="auth-aside-inner">
                <p class="auth-quote">Ruang kerja rekrutmen MARS</p>
                <p class="auth-attribution mb-0">Dasbor ini hanya untuk pengguna yang memiliki akun.</p>
            </div>
        </aside>
    </div>
@endsection
