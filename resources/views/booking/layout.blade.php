<!DOCTYPE html>
<html lang="{{ $locale ?? 'en' }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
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
    // tl_locale cookie, so the patient stays on the step they are on. A screen answered straight from a
    // form post passes $switchUrl: a GET that shows that same screen again (BookingPublicController::screen).
    $localeUrls = [
        'en' => isset($switchUrl) ? $switchUrl.'?lang=en' : request()->fullUrlWithQuery(['lang' => 'en']),
        'ar' => isset($switchUrl) ? $switchUrl.'?lang=ar' : request()->fullUrlWithQuery(['lang' => 'ar']),
    ];
@endphp
<body class="flex flex-col font-sans text-base leading-relaxed text-tl-text antialiased">
    {{-- Top bar: logo to the public home page, language switch. --}}
    <header class="bg-white" data-public-nav data-booking-header>
        <div class="tlb-gutter mx-auto flex min-h-14 max-w-[640px] items-center justify-between gap-3 py-1.5">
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

    {{-- Said once when a form is sent and its button turns into a spinner (booking-public.js). --}}
    <p class="sr-only" role="status" aria-live="polite" data-busy-status data-label="{{ __('booking.please_wait') }}"></p>

    <main class="tlb-gutter mx-auto w-full max-w-[640px] flex-1 pt-4 pb-8 sm:pt-8 sm:pb-10" id="main-content" tabindex="-1">
        {{-- Who you book with and where. Phone: flat, the location on one line. Tablet and up: a card. --}}
        <section class="tlb-card tlb-headcard flex flex-col gap-3" aria-label="{{ __('booking.online_booking') }}">
            <div class="flex min-w-0 items-center gap-3" @if (isset($therapist) && $therapist) data-therapist-id="{{ $therapist->id }}" @endif>
                @if (! empty($headerPhotoUrl))
                    <img class="size-12 flex-none rounded-full object-cover" src="{{ $headerPhotoUrl }}" alt="" width="48" height="48" data-therapist-photo>
                @else
                    {{-- White on the darker brand blue (5.2:1); on the plain blue it was 4.3:1. --}}
                    <span class="inline-flex size-12 flex-none items-center justify-center rounded-full bg-tl-blue-dark text-base font-bold text-white" aria-hidden="true" data-therapist-initials>{{ isset($therapist) && $therapist ? $therapist->initials() : 'T' }}</span>
                @endif
                <div class="min-w-0">
                    <p class="m-0 truncate text-[1.05rem] leading-tight font-bold" data-therapist-name>{{ isset($therapist) && $therapist ? ($therapistName ?? $therapist->fullName()) : __('booking.brand') }}</p>
                    {{-- Several locations, or the one the patient picked: a plain line, not a box. --}}
                    @if (($headerMode ?? 'auto') === 'chosen' && ($headerLocation ?? null))
                        <p class="m-0 mt-0.5 flex min-w-0 flex-wrap items-center gap-x-3 text-sm text-tl-muted" data-header-chosen>
                            <span class="inline-flex min-w-0 items-center gap-1"><x-heroicon-o-map-pin class="size-4 flex-none" aria-hidden="true" /><span class="truncate font-semibold text-tl-text">{{ $headerLocation->name }}</span></span>
                            @if ($headerChangeUrl ?? null)
                                <a class="tlb-link -my-3 inline-flex min-h-11 items-center font-semibold" href="{{ $headerChangeUrl }}">{{ __('booking.time.change_location') }}</a>
                            @endif
                        </p>
                    @elseif (($headerMode ?? 'auto') === 'auto' && ! ($headerLocation ?? null) && ($headerLocationCount ?? 0) > 1)
                        <p class="m-0 mt-0.5 inline-flex items-center gap-1 text-sm text-tl-muted" data-header-locations>
                            <x-heroicon-o-map-pin class="size-4 flex-none" aria-hidden="true" />{{ __('booking.landing.locations_count', ['count' => $headerLocationCount]) }}
                        </p>
                    @endif
                </div>
            </div>

            @if (($headerMode ?? 'auto') === 'auto' && ($headerLocation ?? null))
                {{-- Phone: pin, name and Directions on one line. Tablet and up: the address under the name. --}}
                <div class="grid min-w-0 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-2 text-sm sm:grid-cols-[auto_minmax(0,1fr)] sm:gap-x-2.5 sm:rounded-brand-control sm:border sm:border-tl-border sm:bg-tl-tint sm:px-3.5 sm:py-2.5" data-header-location>
                    <x-heroicon-o-map-pin class="size-5 flex-none text-tl-blue sm:row-span-3 sm:self-start" aria-hidden="true" />
                    <p class="m-0 truncate font-bold">{{ $headerLocation->name }}</p>
                    @if (trim((string) $headerLocation->address) !== '')
                        <p class="m-0 hidden text-tl-muted sm:col-start-2 sm:block">{{ $headerLocation->address }}</p>
                    @endif
                    @if ($headerDirections ?? null)
                        <a class="tlb-link tlb-tap font-semibold sm:col-start-2" href="{{ $headerDirections }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>
                    @endif
                </div>
            @endif
        </section>

        <div class="tlb-card sm:p-8" data-booking-step>
            @yield('content')
        </div>
    </main>

    {{-- Footer bar, pinned to the bottom when the page is short. --}}
    <footer class="bg-white" data-booking-footer>
        <div class="tlb-brand-rule" aria-hidden="true"></div>
        <div class="tlb-gutter mx-auto flex max-w-[640px] flex-col items-center gap-1 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] text-center text-xs text-tl-muted sm:flex-row sm:justify-between sm:gap-2 sm:text-start sm:text-sm">
            <nav class="flex items-center justify-center gap-2" aria-label="{{ __('booking.footer_links') }}">
                <a class="tlb-link tlb-tap justify-center px-2" href="{{ route('policies', ['locale' => $currentLocale]) }}">{{ __('booking.terms') }}</a>
                <a class="tlb-link tlb-tap justify-center px-2" href="{{ route('policies', ['locale' => $currentLocale]) }}#security-and-privacy">{{ __('booking.privacy') }}</a>
            </nav>
            {{-- The brand once: the year and the logo on one line. --}}
            <p class="m-0 inline-flex items-center gap-2">
                <span class="me-2">{{ \App\Support\Localization\PublicTranslator::trans('booking.copyright', ['year' => (int) now()->year]) }}</span>
                <span>{{ __('booking.powered_by') }}</span>
                <a class="tl-nav__logo tlb-footer-logo" href="{{ route('public.home', ['locale' => $currentLocale]) }}">
                    <span class="tl-nav__logo-crop"><img class="tl-nav__logo-img" src="{{ asset('Images/Logo-dashboards.webp') }}" alt="{{ __('public/nav.logo_alt') }}" decoding="async" loading="lazy"></span>
                </a>
            </p>
        </div>
    </footer>
</body>
</html>
