@extends('layouts.base')

@section('body-class', 'admin-layout')

@section('body')
    <a class="skip-link" href="#main-content">Lewati ke konten utama</a>
    <div class="admin-app">
        <div class="admin-wrapper" id="admin-wrapper">
            @include('partials.header')
            @include('partials.sidebar')
            <div class="sidebar-backdrop" aria-hidden="true"></div>

            <main class="admin-main" id="main-content" tabindex="-1">
                <div class="container-fluid p-4 p-lg-4">
                    @unless (request()->routeIs('dashboard'))
                        @include('partials.breadcrumb')
                    @endunless
                    @include('partials.flash')
                    @yield('content')
                </div>
            </main>

            @include('partials.footer')
        </div>
    </div>
@endsection
