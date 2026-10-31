<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="turnstile-site-key" content="{{ config('services.turnstile.site_key') }}">
    <title>{{ config('app.name', 'TheraLink') }}</title>
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @viteReactRefresh
    @vite(['resources/js/app/main.tsx'])
</head>
<body class="antialiased">
    <div id="react-root"></div>
</body>
</html>
