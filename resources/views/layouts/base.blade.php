<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#2563eb">
    <title>@yield('title') · MARS</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/mars-mark.svg') }}">
    @section('assets')
        @vite('resources/js/mars.js')
    @show
    @vite('resources/css/mars.scss')
</head>
<body class="@yield('body-class')" data-page="@yield('body-page')">
    @yield('body')
</body>
</html>
