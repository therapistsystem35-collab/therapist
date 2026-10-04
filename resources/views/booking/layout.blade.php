<!DOCTYPE html>
<html lang="{{ $locale ?? 'en' }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#0A1F2E">
    <title>@yield('title', __('booking.meta_title'))</title>
    @include('partials.favicon')
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite('resources/css/booking-public.css')
    @stack('head')
</head>
<body class="bg-tl-page font-sans text-base leading-relaxed text-tl-text antialiased">
    <header class="flex items-center justify-between bg-tl-navy px-4 py-3 text-white">
        <span class="font-bold tracking-wide">{{ __('booking.brand') }}</span>
        <a class="inline-flex min-h-8 items-center text-white underline" lang="{{ __('booking.language_switch_target') }}" href="{{ request()->fullUrlWithQuery(['lang' => __('booking.language_switch_target')]) }}">{{ __('booking.language_switch') }}</a>
    </header>

    <main class="mx-auto max-w-[560px] px-4 pt-5 pb-12 sm:pt-8" id="main-content" tabindex="-1">
        @if (isset($therapist))
            <p class="mb-2 flex items-center gap-2.5 font-semibold text-tl-muted">
                <span class="inline-flex size-9 items-center justify-center rounded-full bg-tl-blue text-sm font-bold text-white" aria-hidden="true">{{ $therapist->initials() }}</span>
                <span>{{ $therapist->fullName() }}</span>
            </p>
        @endif

        @yield('content')
    </main>
</body>
</html>
