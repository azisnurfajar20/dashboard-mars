@extends('layouts.base')

@section('body')
    <a class="skip-link" href="#main-content">Lewati ke konten utama</a>
    <div class="admin-app">
        <div class="admin-wrapper" id="admin-wrapper">
            @include('partials.header')
            @include('partials.sidebar')

            <main class="admin-main" id="main-content" tabindex="-1">
                <div class="container-fluid p-4">
                    @include('partials.breadcrumb')
                    @include('partials.flash')
                    @yield('content')
                </div>
            </main>

            @include('partials.footer')
        </div>
    </div>
@endsection
