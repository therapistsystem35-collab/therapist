<!DOCTYPE html>
<html lang="{{ $locale ?? 'en' }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#ffffff">
    <title>@yield('title', __('booking.meta_title'))</title>
    @include('partials.favicon')
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/booking-public.css', 'resources/js/booking-public.js'])
    @stack('head')
</head>
<body class="flex min-h-screen flex-col bg-tl-canvas font-sans text-base leading-relaxed text-tl-text antialiased">
    <header class="border-b border-tl-line bg-white">
        <div class="mx-auto flex max-w-[960px] flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3">
            <div class="order-1 flex min-w-0 flex-1 items-center gap-3">
                @if (isset($therapist) && $therapist)
                    <span class="inline-flex size-11 flex-none items-center justify-center rounded-full bg-tl-blue text-base font-bold text-white" aria-hidden="true">{{ $therapist->initials() }}</span>
                    <div class="min-w-0">
                        <p class="m-0 truncate font-bold leading-tight">{{ $therapist->fullName() }}</p>
                        <p class="m-0 text-sm text-tl-muted">{{ __('booking.online_booking') }}</p>
                    </div>
                @else
                    <span class="inline-flex size-11 flex-none items-center justify-center rounded-full bg-tl-blue text-base font-bold text-white" aria-hidden="true">T</span>
                    <div class="min-w-0">
                        <p class="m-0 truncate font-bold leading-tight">{{ __('booking.brand') }}</p>
                        <p class="m-0 text-sm text-tl-muted">{{ __('booking.online_booking') }}</p>
                    </div>
                @endif
            </div>

            <a class="tlb-link order-2 inline-flex min-h-8 flex-none items-center text-sm font-semibold no-underline sm:order-3" lang="{{ __('booking.language_switch_target') }}" href="{{ request()->fullUrlWithQuery(['lang' => __('booking.language_switch_target')]) }}">{{ __('booking.language_switch') }}</a>

            @if (($headerLocation ?? null) || ($headerLocationCount ?? 0) > 1)
                <div class="order-3 w-full min-w-0 rounded-xl border border-tl-line bg-tl-canvas px-3.5 py-2 text-sm sm:order-2 sm:w-auto sm:max-w-[18rem]">
                    @if ($headerLocation ?? null)
                        <p class="m-0 flex items-center gap-1.5 font-bold"><x-heroicon-o-map-pin class="size-4 flex-none text-tl-blue" aria-hidden="true" /><span class="truncate">{{ $headerLocation->name }}</span></p>
                        @if (trim((string) $headerLocation->address) !== '')
                            <p class="m-0 truncate text-tl-muted">{{ $headerLocation->address }}</p>
                        @endif
                        @if ($headerDirections ?? null)
                            <a class="tlb-link font-semibold" href="{{ $headerDirections }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>
                        @endif
                    @else
                        <p class="m-0 flex items-center gap-1.5 font-bold"><x-heroicon-o-map-pin class="size-4 flex-none text-tl-blue" aria-hidden="true" />{{ __('booking.landing.locations_count', ['count' => $headerLocationCount]) }}</p>
                    @endif
                </div>
            @endif
        </div>
    </header>

    <main class="mx-auto w-full max-w-[960px] flex-1 px-4 py-6 sm:py-10" id="main-content" tabindex="-1">
        <div class="rounded-2xl border border-tl-line bg-white p-5 shadow-sm sm:p-8">
            @yield('content')
        </div>
    </main>

    <footer class="mx-auto w-full max-w-[960px] px-4 pb-8 text-center text-sm text-tl-muted">
        <p class="m-0">{{ __('booking.powered_by') }} <strong class="text-tl-text">{{ __('booking.brand') }}</strong></p>
        <p class="mt-1 mb-0">
            <a class="tlb-link" href="{{ route('policies', ['locale' => $locale ?? 'en']) }}">{{ __('booking.terms') }}</a>
            <span aria-hidden="true">·</span>
            <a class="tlb-link" href="{{ route('policies', ['locale' => $locale ?? 'en']) }}#security-and-privacy">{{ __('booking.privacy') }}</a>
        </p>
    </footer>
</body>
</html>
