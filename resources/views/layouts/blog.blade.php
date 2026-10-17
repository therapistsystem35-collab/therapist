<!DOCTYPE html>
<html lang="{{ $locale ?? app()->getLocale() }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FAFBFD">
    @include('public.partials.site-verification')
    {{ $head }}
    @include('partials.favicon')
    <link rel="alternate" type="application/rss+xml" title="{{ config('app.name', 'TheraLink') }} Blog" href="{{ route('blog.feed', ['locale' => $locale ?? app()->getLocale()]) }}">
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @if (($locale ?? 'en') === 'ar')
        <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @endif
    @if (isset($articleFont) && ($locale ?? 'en') === 'en')
        <link rel="preload" href="{{ asset('fonts/literata/literata-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @endisset
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}?v={{ filemtime(public_path('css/filament/public/home.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/blog.css') }}?v={{ filemtime(public_path('css/filament/public/blog.css')) }}">
    <script src="{{ asset('js/blog.js') }}?v={{ filemtime(public_path('js/blog.js')) }}" defer nonce="{{ $cspNonce ?? '' }}"></script>
</head>
<body class="{{ $bodyClass ?? 'tl-blog-page' }}">
    @include('partials.public-nav', ['publicLocaleUrls' => $publicLocaleUrls ?? null])
    {{ $slot }}
    @include('partials.public-footer')
</body>
</html>
