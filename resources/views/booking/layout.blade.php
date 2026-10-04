<!DOCTYPE html>
<html lang="{{ $locale ?? 'en' }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#FFFFFF">
    <title>@yield('title', __('booking.meta_title'))</title>
    @include('partials.favicon')
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/booking-public.css', 'resources/js/booking-public.js'])
    @stack('head')
</head>
@php
    $currentLocale = $locale ?? 'en';
    // Same switcher as the public site. Here the language travels as ?lang= and lands in the same
    // tl_locale cookie, so the patient stays on the step they are on.
    $localeUrls = [
        'en' => request()->fullUrlWithQuery(['lang' => 'en']),
        'ar' => request()->fullUrlWithQuery(['lang' => 'ar']),
    ];
@endphp
<body class="flex min-h-screen min-h-svh flex-col font-sans text-base leading-relaxed text-tl-text antialiased">
    {{-- Top bar: logo to the public home page, language switch. --}}
    <header class="bg-white" data-public-nav data-booking-header>
        <div class="mx-auto flex max-w-[960px] items-center justify-between gap-4 px-4 py-2">
            <a class="tl-nav__logo" href="{{ route('public.home', ['locale' => $currentLocale]) }}">
                <span class="tl-nav__logo-crop">
                    <img class="tl-nav__logo-img" src="{{ asset('Images/Logo-dashboards.webp') }}" alt="{{ __('public/nav.logo_alt') }}" decoding="async">
                </span>
            </a>
            @include('partials.public-locale-switcher', [
                'currentLocale' => $currentLocale,
                'localeUrls' => $localeUrls,
                'menuId' => 'tl-booking-locale-menu',
                'variant' => 'bar',
            ])
        </div>
        <div class="tlb-brand-rule" aria-hidden="true"></div>
    </header>
    <script src="{{ asset('js/filament/public/public-nav.js') }}?v={{ filemtime(public_path('js/filament/public/public-nav.js')) }}" nonce="{{ $cspNonce ?? '' }}"></script>

    <main class="mx-auto w-full max-w-[960px] flex-1 px-4 pt-5 pb-10 sm:pt-8" id="main-content" tabindex="-1">
        {{-- Therapist card: who you book with and where. --}}
        <section class="tlb-card mb-5 flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5" aria-label="{{ __('booking.online_booking') }}">
            <div class="flex min-w-0 items-center gap-3">
                @if (! empty($headerPhotoUrl))
                    <img class="size-12 flex-none rounded-full object-cover" src="{{ $headerPhotoUrl }}" alt="" width="48" height="48" data-therapist-photo>
                @else
                    <span class="inline-flex size-12 flex-none items-center justify-center rounded-full bg-tl-blue text-base font-bold text-white" aria-hidden="true">{{ isset($therapist) && $therapist ? $therapist->initials() : 'T' }}</span>
                @endif
                <div class="min-w-0">
                    <p class="m-0 truncate text-[1.05rem] leading-tight font-bold" data-therapist-name>{{ isset($therapist) && $therapist ? ($therapistName ?? $therapist->fullName()) : __('booking.brand') }}</p>
                    <p class="m-0 text-sm text-tl-muted">{{ __('booking.online_booking') }}</p>
                </div>
            </div>

            @if (($headerLocation ?? null) || ($headerLocationCount ?? 0) > 1)
                <div class="flex min-w-0 items-start gap-2.5 rounded-brand-control border border-tl-border bg-tl-tint px-3.5 py-2.5 text-sm sm:max-w-[20rem]">
                    <x-heroicon-o-map-pin class="mt-0.5 size-5 flex-none text-tl-blue" aria-hidden="true" />
                    <div class="min-w-0">
                        @if ($headerLocation ?? null)
                            <p class="m-0 truncate font-bold">{{ $headerLocation->name }}</p>
                            @if (trim((string) $headerLocation->address) !== '')
                                <p class="m-0 text-tl-muted">{{ $headerLocation->address }}</p>
                            @endif
                            @if ($headerDirections ?? null)
                                <a class="tlb-link inline-flex min-h-8 items-center font-semibold" href="{{ $headerDirections }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>
                            @endif
                        @else
                            <p class="m-0 font-bold">{{ __('booking.landing.locations_count', ['count' => $headerLocationCount]) }}</p>
                        @endif
                    </div>
                </div>
            @endif
        </section>

        <div class="tlb-card p-5 sm:p-8">
            @yield('content')
        </div>
    </main>

    {{-- Footer bar, pinned to the bottom when the page is short. --}}
    <footer class="bg-white" data-booking-footer>
        <div class="tlb-brand-rule" aria-hidden="true"></div>
        <div class="mx-auto flex max-w-[960px] flex-col items-center gap-2 px-4 py-3 text-sm text-tl-muted sm:flex-row sm:justify-between">
            <p class="m-0">{{ \App\Support\Localization\PublicTranslator::trans('booking.copyright', ['year' => (int) now()->year]) }}</p>
            <nav class="flex items-center gap-1" aria-label="{{ __('booking.footer_links') }}">
                <a class="tlb-link inline-flex min-h-11 min-w-11 items-center justify-center px-2" href="{{ route('policies', ['locale' => $currentLocale]) }}">{{ __('booking.terms') }}</a>
                <a class="tlb-link inline-flex min-h-11 min-w-11 items-center justify-center px-2" href="{{ route('policies', ['locale' => $currentLocale]) }}#security-and-privacy">{{ __('booking.privacy') }}</a>
            </nav>
            <p class="m-0 inline-flex items-center gap-2">
                <span>{{ __('booking.powered_by') }}</span>
                <a class="tl-nav__logo tlb-footer-logo" href="{{ route('public.home', ['locale' => $currentLocale]) }}">
                    <span class="tl-nav__logo-crop"><img class="tl-nav__logo-img" src="{{ asset('Images/Logo-dashboards.webp') }}" alt="{{ __('public/nav.logo_alt') }}" decoding="async" loading="lazy"></span>
                </a>
            </p>
        </div>
    </footer>
</body>
</html>
