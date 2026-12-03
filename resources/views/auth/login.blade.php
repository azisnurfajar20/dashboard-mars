@extends('layouts.auth')

@section('title', 'Masuk')

@section('content')
    <div class="auth-heading">
        <h1>Masuk</h1>
        <p>Gunakan email dan kata sandi akun MARS Anda.</p>
    </div>

    @include('partials.flash')

    <form class="auth-form" action="{{ route('login.store') }}" method="POST">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="login-email">Alamat email</label>
            <input type="email" class="form-control @error('email') is-invalid @enderror" id="login-email"
                   name="email" value="{{ old('email') }}" autocomplete="username" autocapitalize="none" spellcheck="false" required
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')
                <div class="invalid-feedback" role="alert" id="email-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <div class="form-label-row">
                <label class="form-label" for="login-password">Kata sandi</label>
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}">Lupa kata sandi?</a>
                @endif
            </div>
            <div class="auth-password">
                <input type="password" :type="showPassword ? 'text' : 'password'"
                       class="form-control @error('password') is-invalid @enderror" id="login-password"
                       name="password" autocomplete="current-password" required
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                <button type="button" class="auth-password-toggle" x-on:click="togglePassword" x-cloak
                        aria-controls="login-password" :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'">
                    <i class="bi" :class="showPassword ? 'bi-eye-slash' : 'bi-eye'" aria-hidden="true"></i>
                </button>
                @error('password')
                    <div class="invalid-feedback" role="alert" id="password-error">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <button type="submit" class="btn btn-primary w-100"><span>Masuk</span></button>
    </form>
@endsection
