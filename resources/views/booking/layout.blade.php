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
    <link rel="stylesheet" href="{{ asset('css/booking/booking.css') }}?v={{ filemtime(public_path('css/booking/booking.css')) }}">
    @stack('head')
</head>
<body class="bk-body">
    <header class="bk-header">
        <span class="bk-brand">{{ __('booking.brand') }}</span>
        <a class="bk-lang" lang="{{ __('booking.language_switch_target') }}" href="{{ request()->fullUrlWithQuery(['lang' => __('booking.language_switch_target')]) }}">{{ __('booking.language_switch') }}</a>
    </header>

    <main class="bk-main" id="main-content" tabindex="-1">
        @if (isset($therapist))
            <p class="bk-therapist">
                <span class="bk-avatar" aria-hidden="true">{{ $therapist->initials() }}</span>
                <span>{{ $therapist->fullName() }}</span>
            </p>
        @endif

        @yield('content')
    </main>
</body>
</html>
