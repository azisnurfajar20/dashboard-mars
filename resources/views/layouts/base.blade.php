<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#06509B">
    <title>@yield('title') · MARS</title>
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v=20261210">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=20261210">
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('favicon-48x48.png') }}?v=20261210">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}?v=20261210">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=20261210">
    @section('assets')
        @vite('resources/js/mars.js')
    @show
    @vite('resources/css/mars.scss')
</head>
<body class="@yield('body-class')" data-page="@yield('body-page')">
    @yield('body')
</body>
</html>
