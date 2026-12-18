<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['app-dark' => auth()->user()?->theme === \App\Enums\UserTheme::DARK])>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>

    <link href="https://fonts.cdnfonts.com/css/lato" rel="stylesheet">

    <!-- CSS yield -->
    @yield('css')

    @routes

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/sass/app.scss'])
    @inertiaHead
</head>

<body>
    @inertia
<!-- impeccable-live-start -->
<script src="http://localhost:8400/live.js"></script>
<!-- impeccable-live-end -->
</body>

@vite(['resources/js/app.ts'])

</html>
