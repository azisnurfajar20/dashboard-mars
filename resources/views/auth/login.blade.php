@extends('layouts.auth')

@section('title', 'Masuk')

@section('content')
    <div class="auth-heading">
        <h1>Masuk</h1>
        <p>Gunakan email dan kata sandi akun MARS Anda.</p>
    </div>

    <form class="auth-form" action="{{ route('login.store') }}" method="POST">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="login-email">Alamat email</label>
            <input type="email" id="login-email" name="email" value="{{ old('email') }}"
                   class="form-control @error('email') is-invalid @enderror"
                   autocomplete="username" autocapitalize="none" spellcheck="false" required
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')
                <div class="invalid-feedback" role="alert" id="email-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4">
            <label class="form-label" for="login-password">Kata sandi</label>
            <div class="auth-password">
                <input type="password" id="login-password" name="password"
                       class="form-control @error('password') is-invalid @enderror"
                       autocomplete="current-password" required
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                <button type="button" class="auth-password-toggle" aria-controls="login-password" aria-label="Tampilkan kata sandi" hidden>
                    <i class="bi bi-eye" aria-hidden="true"></i>
                </button>
            </div>
            @error('password')
                <div class="invalid-feedback d-block" role="alert" id="password-error">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100">Masuk</button>
    </form>
@endsection
