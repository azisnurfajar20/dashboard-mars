@extends('layouts.base')

@section('body')
    <a class="skip-link" href="#main-content">Lewati ke konten utama</a>
    @include('partials.header')
    @include('partials.sidebar')

    <main class="admin-main" id="main-content" tabindex="-1">
        <div class="container-fluid px-4 py-5">
            @include('partials.breadcrumb')
            @include('partials.flash')
            @yield('content')
        </div>
    </main>

    @include('partials.footer')
@endsection
