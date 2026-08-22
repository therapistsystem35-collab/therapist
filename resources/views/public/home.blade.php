<!DOCTYPE html>
<html lang="{{ $locale ?? app()->getLocale() }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FAFBFD">
    <title>{{ __('public/seo.title') }}</title>
    <meta
        name="description"
        content="{{ __('public/seo.description') }}"
    >

    @php
        $publicHomeUrl = url('/'.($locale ?? 'en').'/home');
        $ogLocale = ($locale ?? 'en') === 'ar' ? 'ar_SA' : 'en_US';
    @endphp

    {{-- Canonical + Open Graph --}}
    <link rel="canonical" href="{{ $publicHomeUrl }}">
    <link rel="alternate" hreflang="en" href="{{ url('/en/home') }}">
    <link rel="alternate" hreflang="ar" href="{{ url('/ar/home') }}">
    <link rel="alternate" hreflang="x-default" href="{{ url('/en/home') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ __('public/seo.og_title') }}">
    <meta property="og:description" content="{{ __('public/seo.og_description') }}">
    <meta property="og:url" content="{{ $publicHomeUrl }}">
    <meta property="og:locale" content="{{ $ogLocale }}">
    <meta property="og:image" content="https://theralink.cloud/Images/homepage.webp">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ __('public/seo.twitter_title') }}">
    <meta name="twitter:description" content="{{ __('public/seo.twitter_description') }}">
    <meta name="twitter:image" content="https://theralink.cloud/Images/homepage.webp">

    {{-- Favicon --}}
    @include('partials.favicon')

    {{-- Manrope — self-hosted WOFF2, single face for headings + body. --}}
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>

    {{-- IBM Plex Sans Arabic — self-hosted WOFF2 for RTL locale. --}}
    <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>

    {{-- Hero lifestyle scene — LCP candidate on homepage. --}}
    <link rel="preload" href="{{ asset('Images/homepage.webp') }}" as="image" type="image/webp">

    {{-- Feature wheel default preview — the remaining screenshots lazy-load. --}}
    <link rel="preload" href="{{ asset('Images/spin-images/patient records.webp') }}" as="image" type="image/webp">


    {{-- Shared nav / footer / .tl-btn tokens from home.css --}}
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/shared/nationality-select.css') }}">

    {{-- Homepage-specific: hero, sections, plan cards --}}
    <link rel="stylesheet" href="{{ asset('css/public-home.css') }}?v={{ filemtime(public_path('css/public-home.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/waiting-list.css') }}?v={{ filemtime(public_path('css/filament/public/waiting-list.css')) }}">

    {{-- Structured data — SoftwareApplication (TheraLink is practice-management
         software, not a healthcare provider; per the Policies page's own wording). --}}
    <script type="application/ld+json" nonce="{{ $cspNonce }}">
    {
        "@@context": "https://schema.org",
        "@@type": "SoftwareApplication",
        "name": @json(__('public/seo.schema_name')),
        "url": @json($publicHomeUrl),
        "description": @json(__('public/seo.schema_description')),
        "applicationCategory": @json(__('public/seo.schema_application_category')),
        "operatingSystem": @json(__('public/seo.schema_operating_system')),
        "inLanguage": @json($locale ?? 'en')
    }
    </script>
    <script type="application/ld+json" nonce="{{ $cspNonce }}">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": @json(__('public/seo.organization_name')),
        "url": "https://theralink.cloud",
        "logo": "https://theralink.cloud/Images/Logo-dashboards.webp",
        {{-- add verified social/profile URLs here --}}
        "sameAs": []
    }
    </script>

    {{-- Inline: add .js-ready to <html> synchronously so CSS can gate hero-reveal and
         data-reveal elements on it. If the deferred public-home.js fails to load, the
         timeout below force-reveals all remaining hidden elements so nothing stays
         permanently invisible. --}}
    <script nonce="{{ $cspNonce }}">
    (function(){
        document.documentElement.classList.add('js-ready');
        var hero = document.querySelector('.tl-ph-hero');
        if (hero) {
            hero.classList.add('hero-loading');
        }
        setTimeout(function(){
            if (hero && !hero.classList.contains('hero-ready')) {
                hero.classList.remove('hero-loading');
                hero.classList.add('hero-ready');
                hero.classList.add('hero-chain-walking');
                var w = hero.querySelector('.tl-ph-hero__walker');
                if (w) { w.setAttribute('opacity', '1'); }
                var walkMotion = document.getElementById('tlHeroWalk');
                if (walkMotion && typeof walkMotion.beginElement === 'function') {
                    walkMotion.beginElement();
                }
            }
            // Fallback: reveal any data-reveal elements not yet revealed by the observer
            var els = document.querySelectorAll('[data-reveal]:not(.is-revealed)');
            for (var i = 0; i < els.length; i++) { els[i].classList.add('is-revealed'); }
        }, 2000);
    })();
    </script>
</head>
<body class="tl-home-page">

@include('partials.public-nav')

{{-- ============================================================
     HERO — Full-bleed lifestyle photo with overlaid copy + cards
     ============================================================ --}}
@php
    $heroFeatureCards = [
        [
            'slug' => 'appointments',
            'title' => __('public/hero.card_appointments_title'),
            'copy' => __('public/hero.card_appointments_copy'),
            'icon' => 'heroicon-o-calendar-days',
            'tone' => 'blue',
        ],
        [
            'slug' => 'whatsapp',
            'title' => __('public/hero.card_whatsapp_title'),
            'copy' => __('public/hero.card_whatsapp_copy'),
            'icon_asset' => 'Images/icons/whatsapp.svg',
            'tone' => 'green',
        ],
        [
            'slug' => 'session-notes',
            'title' => __('public/hero.card_session_notes_title'),
            'copy' => __('public/hero.card_session_notes_copy'),
            'icon' => 'heroicon-o-clipboard-document-list',
            'tone' => 'blue',
        ],
        [
            'slug' => 'patient-records',
            'title' => __('public/hero.card_patient_records_title'),
            'copy' => __('public/hero.card_patient_records_copy'),
            'icon' => 'heroicon-o-user-group',
            'tone' => 'green',
        ],
        [
            'slug' => 'progress',
            'title' => __('public/hero.card_progress_title'),
            'copy' => __('public/hero.card_progress_copy'),
            'icon' => 'heroicon-o-chart-bar',
            'tone' => 'blue',
        ],
    ];
@endphp

<section class="tl-ph-hero" aria-labelledby="tl-ph-hero-heading">
    <div class="tl-ph-hero__loader" aria-hidden="true">
        <x-logo-loader size="lg" overlay />
    </div>

    <div class="tl-ph-hero__media" aria-hidden="true">
        <img
            class="tl-ph-hero__bg"
            src="{{ asset('Images/homepage.webp') }}"
            alt=""
            width="1672"
            height="941"
            decoding="async"
            fetchpriority="high"
        >
    </div>

    <div class="tl-ph-hero__inner">

        {{-- Copy overlaid on the image's light left side --}}
        <div class="tl-ph-hero__copy">
            <p class="tl-ph-hero__eyebrow" data-hero-animate>
                <span class="tl-ph-hero__eyebrow-line">{{ __('public/hero.eyebrow_line_1') }}</span>
                <span class="tl-ph-hero__eyebrow-line tl-ph-hero__eyebrow-line--accent">{{ __('public/hero.eyebrow_line_2') }}</span>
            </p>

            <h1 id="tl-ph-hero-heading" class="tl-ph-hero__heading" data-hero-animate>
                <span class="tl-ph-hero__heading-line">{{ __('public/hero.heading_line_1') }}</span>
                <span class="tl-ph-hero__heading-line tl-ph-hero__heading-line--accent">{{ __('public/hero.heading_line_2') }}</span>
            </h1>

            <p class="tl-ph-hero__support" data-hero-animate>
                {!! __('public/hero.support') !!}
            </p>

            <div class="tl-ph-hero__actions" data-hero-animate>
                <a href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}" class="tl-btn tl-ph-hero__cta tl-ph-hero__cta--primary">
                    {{ __('public/hero.primary_cta') }}
                    <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                </a>
                <a href="#features" class="tl-btn tl-ph-hero__cta tl-ph-hero__cta--ghost">
                    {{ __('public/hero.secondary_cta') }}
                </a>
            </div>
        </div>

        {{-- Feature cards + connector chain over the image's right/subject side --}}
        <div class="tl-ph-hero__scene" aria-hidden="true">
            <div class="tl-ph-hero__visual">
                <div class="tl-ph-hero__mobile-photo">
                    <img
                        class="tl-ph-hero__mobile-photo-image"
                        src="{{ asset('Images/homepage.webp') }}"
                        alt=""
                        width="1672"
                        height="941"
                        decoding="async"
                    >
                </div>

                <svg
                    class="tl-ph-hero__connectors tl-ph-hero__connectors--desktop"
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    focusable="false"
                    aria-hidden="true"
                >
                    {{-- One continuous thread through all five card-edge junctions. --}}
                    <path
                        id="tl-hero-chain-path"
                        class="tl-ph-hero__connector"
                        pathLength="1"
                        d="M 71 9 C 84 12, 85 20, 66 25 C 78 31, 81 37, 70 43 C 58 49, 57 56, 70 62 C 82 70, 90 88, 84 98"
                    />
                    <circle class="tl-ph-hero__connector-node" cx="71" cy="9" r="1"/>
                    <circle class="tl-ph-hero__connector-node" cx="66" cy="25" r="1"/>
                    <circle class="tl-ph-hero__connector-node" cx="70" cy="43" r="1"/>
                    <circle class="tl-ph-hero__connector-node" cx="70" cy="62" r="1"/>
                    <circle class="tl-ph-hero__connector-node" cx="84" cy="98" r="1"/>
                    <circle class="tl-ph-hero__walker" cx="71" cy="9" r="1.4" opacity="0">
                        <animateMotion id="tlHeroWalk" dur="3.2s" begin="indefinite" repeatCount="indefinite" calcMode="linear">
                            <mpath href="#tl-hero-chain-path"/>
                        </animateMotion>
                    </circle>
                </svg>

                <svg
                    class="tl-ph-hero__connectors tl-ph-hero__connectors--mobile tl-ph-hero__connectors--mobile-lg"
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    focusable="false"
                    aria-hidden="true"
                >
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--1"
                        pathLength="1"
                        d="M 31 58 C 34 61, 39 64, 40 67"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--2"
                        pathLength="1"
                        d="M 40 67 C 39 72, 32 74, 30 77"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--3"
                        pathLength="1"
                        d="M 30 77 C 31 81, 39 83, 41 86"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--4"
                        pathLength="1"
                        d="M 41 86 C 40 90, 34 92, 32 95"
                    />

                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--1" cx="31" cy="58" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--2" cx="40" cy="67" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--3" cx="30" cy="77" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--4" cx="41" cy="86" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--5" cx="32" cy="95" r="1" />
                </svg>

                <svg
                    class="tl-ph-hero__connectors tl-ph-hero__connectors--mobile tl-ph-hero__connectors--mobile-md"
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    focusable="false"
                    aria-hidden="true"
                >
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--1"
                        pathLength="1"
                        d="M 25 60 C 28 63, 32 66, 33 69"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--2"
                        pathLength="1"
                        d="M 33 69 C 33 73, 26 75, 24 78"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--3"
                        pathLength="1"
                        d="M 24 78 C 25 82, 33 84, 35 87"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--4"
                        pathLength="1"
                        d="M 35 87 C 35 91, 29 93, 27 95"
                    />

                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--1" cx="25" cy="60" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--2" cx="33" cy="69" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--3" cx="24" cy="78" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--4" cx="35" cy="87" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--5" cx="27" cy="95" r="1" />
                </svg>

                <svg
                    class="tl-ph-hero__connectors tl-ph-hero__connectors--mobile tl-ph-hero__connectors--mobile-sm"
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    focusable="false"
                    aria-hidden="true"
                >
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--1"
                        pathLength="1"
                        d="M 23 64 C 26 67, 30 70, 31 73"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--2"
                        pathLength="1"
                        d="M 31 73 C 31 77, 24 79, 22 82"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--3"
                        pathLength="1"
                        d="M 22 82 C 23 85, 31 87, 32 90"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--4"
                        pathLength="1"
                        d="M 32 90 C 32 93, 26 95, 24 97"
                    />

                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--1" cx="23" cy="64" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--2" cx="31" cy="73" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--3" cx="22" cy="82" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--4" cx="32" cy="90" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--5" cx="24" cy="97" r="1" />
                </svg>

                <svg
                    class="tl-ph-hero__connectors tl-ph-hero__connectors--mobile tl-ph-hero__connectors--mobile-xs"
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    focusable="false"
                    aria-hidden="true"
                >
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--1"
                        pathLength="1"
                        d="M 22 66 C 25 69, 29 72, 30 75"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--2"
                        pathLength="1"
                        d="M 30 75 C 30 79, 24 81, 22 84"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--3"
                        pathLength="1"
                        d="M 22 84 C 23 87, 30 89, 31 92"
                    />
                    <path
                        class="tl-ph-hero__connector tl-ph-hero__connector-segment tl-ph-hero__connector-segment--4"
                        pathLength="1"
                        d="M 31 92 C 31 95, 25 97, 23 98"
                    />

                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--1" cx="22" cy="66" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--2" cx="30" cy="75" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--3" cx="22" cy="84" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--4" cx="31" cy="92" r="1" />
                    <circle class="tl-ph-hero__connector-node tl-ph-hero__connector-node--5" cx="23" cy="98" r="1" />
                </svg>

                @foreach ($heroFeatureCards as $card)
                    <article class="tl-ph-hero__fcard tl-ph-hero__fcard--{{ $card['slug'] }} tl-ph-hero__fcard--{{ $card['tone'] }}">
                        <span class="tl-ph-hero__fcard-icon" aria-hidden="true">
                            @if (! empty($card['icon_asset']))
                                <img
                                    class="tl-home-icon tl-ph-hero__brand-icon"
                                    src="{{ asset($card['icon_asset']) }}"
                                    alt=""
                                    width="15"
                                    height="15"
                                >
                            @else
                                <x-dynamic-component :component="$card['icon']" class="tl-home-icon" width="15" height="15" />
                            @endif
                        </span>
                        <div class="tl-ph-hero__fcard-body">
                            <p class="tl-ph-hero__fcard-title">{{ $card['title'] }}</p>
                            <p class="tl-ph-hero__fcard-copy">{{ $card['copy'] }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>

    </div>
</section>

@if ($showWaitingList ?? false)
    @include('public.partials.waiting-list-section')
@endif

{{-- Destinations strip removed — footer and nav cover key links --}}

{{-- SVG sprite — used by the plans partial --}}
<svg class="tl-icon-sprite" aria-hidden="true" focusable="false">
    <symbol id="tl-icon-check" viewBox="0 0 24 24">
        <path d="m5 13 4 4 10-10" />
    </symbol>
    <symbol id="tl-icon-tag" viewBox="0 0 24 24">
        <path d="M10.5 3h3.9a2 2 0 0 1 1.4.6l5.6 5.6a2 2 0 0 1 0 2.8l-6.9 6.9a2 2 0 0 1-2.8 0L5.5 12.5A2 2 0 0 1 5 11.1V7.2A4.2 4.2 0 0 1 10.5 3Z" />
        <circle cx="9.5" cy="9.5" r="1.2" />
    </symbol>
</svg>

<main id="main-content" class="tl-ph-main">

    {{-- ========================================================
         KEY FEATURES — product modules with screenshot slots
         Screenshots live in public/Images/spin-images/.
         ======================================================== --}}
    @php
        $homeFeatures = [
            [
                'slug' => 'patients',
                'title' => __('public/features.patient_records_title'),
                'copy' => __('public/features.patient_records_copy'),
                'icon' => 'heroicon-o-user-group',
                'image' => 'patient records.webp',
            ],
            [
                'slug' => 'appointments',
                'title' => __('public/features.appointment_calendar_title'),
                'copy' => __('public/features.appointment_calendar_copy'),
                'icon' => 'heroicon-o-calendar-days',
                'image' => 'appointment.webp',
            ],
            [
                'slug' => 'cases-sessions',
                'title' => __('public/features.cases_sessions_title'),
                'copy' => __('public/features.cases_sessions_copy'),
                'icon' => 'heroicon-o-clipboard-document-list',
                'image' => 'cases and sessions.webp',
            ],
            [
                'slug' => 'exercises',
                'title' => __('public/features.exercise_library_title'),
                'copy' => __('public/features.exercise_library_copy'),
                'icon' => 'heroicon-o-heart',
                'image' => 'exercises.webp',
            ],
            [
                'slug' => 'templates',
                'title' => __('public/features.clinical_templates_title'),
                'copy' => __('public/features.clinical_templates_copy'),
                'icon' => 'heroicon-o-document-text',
                'image' => 'patient-file.webp',
            ],
            [
                'slug' => 'reminders',
                'title' => __('public/features.whatsapp_reminders_title'),
                'copy' => __('public/features.whatsapp_reminders_copy'),
                'icon' => 'heroicon-o-bell-alert',
                'image' => 'whatsapp.webp',
            ],
            [
                'slug' => 'analytics',
                'title' => __('public/features.practice_analytics_title'),
                'copy' => __('public/features.practice_analytics_copy'),
                'icon' => 'heroicon-o-chart-bar',
                'image' => 'analysis.webp',
            ],
            [
                'slug' => 'income',
                'title' => __('public/features.income_tracking_title'),
                'copy' => __('public/features.income_tracking_copy'),
                'icon' => 'heroicon-o-banknotes',
                'image' => 'income.webp',
            ],
        ];
    @endphp

    <section class="tl-section tl-section--features" id="features" aria-labelledby="tl-features-heading">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">{{ __('public/features.kicker') }}</p>
            <h2 id="tl-features-heading">{{ __('public/features.heading') }}</h2>
        </div>

        <div
            class="tl-feature-showcase"
            data-feature-showcase
            data-feature-count="{{ count($homeFeatures) }}"
            data-reveal
        >
            <div class="tl-wheel" aria-label="{{ __('public/features.spinner_aria_label') }}">
                <span class="tl-wheel__pointer" aria-hidden="true"></span>

                <div class="tl-wheel__viewport" data-wheel-viewport>
                    {{-- Decorative disc only — spokes are siblings so they can orbit without canceling rotation. --}}
                    <div class="tl-wheel__disc" data-wheel-disc aria-hidden="true">
                        <span class="tl-wheel__ring"></span>
                        <span class="tl-wheel__ring tl-wheel__ring--inner"></span>
                    </div>

                    <div class="tl-wheel__hub">
                        <button type="button" class="tl-wheel__spin" data-wheel-spin aria-label="{{ __('public/features.spin_aria_label') }}">
                            <span class="tl-wheel__spin-kicker">{{ __('public/features.spin_label') }}</span>
                            <span class="tl-wheel__spin-title" data-wheel-hub-title>{{ $homeFeatures[0]['title'] }}</span>
                        </button>
                    </div>

                    @foreach ($homeFeatures as $index => $feature)
                        <button
                            type="button"
                            class="tl-wheel__item{{ $index === 0 ? ' is-active' : '' }}"
                            role="option"
                            id="tl-feature-tab-{{ $feature['slug'] }}"
                            aria-selected="{{ $index === 0 ? 'true' : 'false' }}"
                            aria-controls="tl-feature-panel-{{ $feature['slug'] }}"
                            data-feature-tab
                            data-feature-index="{{ $index }}"
                        >
                            <span class="tl-wheel__item-icon" aria-hidden="true">
                                <x-dynamic-component :component="$feature['icon']" class="tl-home-icon" width="18" height="18" />
                            </span>
                            <span class="tl-wheel__item-label">{{ $feature['title'] }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="tl-wheel__mobile-caption" data-feature-mobile-caption>
                    <p class="tl-wheel__mobile-caption-kicker">{{ __('public/features.selected_feature_kicker') }}</p>
                    <h3 class="tl-wheel__mobile-caption-title" data-feature-mobile-title>{{ $homeFeatures[0]['title'] }}</h3>
                    <p class="tl-wheel__mobile-caption-copy" data-feature-mobile-copy>{{ $homeFeatures[0]['copy'] }}</p>
                </div>

                <p class="tl-wheel__hint">{{ __('public/features.wheel_hint') }}</p>
            </div>

            <div class="tl-feature-showcase__stage" aria-live="polite">
                @foreach ($homeFeatures as $index => $feature)
                    <div
                        class="tl-feature-showcase__panel{{ $index === 0 ? ' is-active' : '' }}"
                        id="tl-feature-panel-{{ $feature['slug'] }}"
                        @if ($index !== 0) hidden @endif
                        data-feature-panel
                        data-feature-index="{{ $index }}"
                        data-feature-slug="{{ $feature['slug'] }}"
                        data-feature-title="{{ $feature['title'] }}"
                        data-feature-copy="{{ $feature['copy'] }}"
                    >
                        <figure class="tl-feature-showcase__media">
                            @if (! empty($feature['image']))
                                <img
                                    src="{{ asset('Images/spin-images/'.$feature['image']) }}"
                                    alt="{{ __('public/features.screenshot_alt', ['title' => $feature['title']]) }}"
                                    width="895"
                                    height="560"
                                    loading="{{ $index === 0 ? 'eager' : 'lazy' }}"
                                    decoding="{{ $index === 0 ? 'sync' : 'async' }}"
                                >
                            @else
                                <div
                                    class="tl-feature-showcase__placeholder"
                                    role="img"
                                    aria-label="{{ __('public/features.screenshot_placeholder_aria_label', ['title' => $feature['title']]) }}"
                                >
                                    <span class="tl-feature-showcase__placeholder-icon" aria-hidden="true">
                                        <x-dynamic-component :component="$feature['icon']" class="tl-home-icon" width="28" height="28" />
                                    </span>
                                    <span class="tl-feature-showcase__placeholder-label">{{ __('public/features.add_screenshot') }}</span>
                                    <span class="tl-feature-showcase__placeholder-file">{{ $feature['slug'] }}.png</span>
                                </div>
                            @endif
                        </figure>
                        <div class="tl-feature-showcase__caption">
                            <h3 class="tl-feature-showcase__caption-title">{{ $feature['title'] }}</h3>
                            <p class="tl-feature-showcase__caption-copy">{{ $feature['copy'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>


    {{-- ========================================================
         PROBLEM → SOLUTION
         ======================================================== --}}
    <section class="tl-section tl-section--bridge" id="problem-solution" aria-labelledby="tl-bridge-heading">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">{!! __('public/features.problem_solution_kicker') !!}</p>
            <h2 id="tl-bridge-heading">{{ __('public/features.problem_solution_heading') }}</h2>
        </div>

        <div class="tl-swap" data-reveal>
            <div class="tl-swap__legend" aria-hidden="true">
                <span class="tl-swap__legend-from">{{ __('public/features.before_label') }}</span>
                <span class="tl-swap__legend-gap"></span>
                <span class="tl-swap__legend-to">{{ __('public/features.with_theralink_label') }}</span>
            </div>

            <ul class="tl-swap__list">
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">{{ __('public/features.before_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-folder-open class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.problem_patient_information') }}</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">{{ __('public/features.with_theralink_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-folder class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.solution_patient_records') }}</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">{{ __('public/features.before_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-calendar-days class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.problem_manual_appointments') }}</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">{{ __('public/features.with_theralink_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-calendar class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.solution_clinical_file_appointments') }}</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">{{ __('public/features.before_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-chart-bar class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.problem_progress_tracking') }}</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">{{ __('public/features.with_theralink_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-presentation-chart-line class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.solution_progress_tracking') }}</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">{{ __('public/features.before_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-clipboard-document-list class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.problem_paperwork') }}</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">{{ __('public/features.with_theralink_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-document-check class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.solution_notes_reports') }}</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">{{ __('public/features.before_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-bell-alert class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.problem_followups') }}</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">{{ __('public/features.with_theralink_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-bell class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.solution_followups') }}</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">{{ __('public/features.before_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-clock class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.problem_admin_time') }}</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">{{ __('public/features.with_theralink_label') }}</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-heart class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>{{ __('public/features.solution_chair_side_time') }}</span>
                    </div>
                </li>
            </ul>
        </div>
    </section>

    {{-- ========================================================
         TESTIMONIALS — infinite auto carousel (no names)
         ======================================================== --}}
    @php
        $homeTestimonials = [
            __('public/features.testimonial_1'),
            __('public/features.testimonial_2'),
            __('public/features.testimonial_3'),
            __('public/features.testimonial_4'),
            __('public/features.testimonial_5'),
            __('public/features.testimonial_6'),
        ];
    @endphp

    <section class="tl-section tl-section--trust" id="testimonials" aria-labelledby="tl-testimonials-heading">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">{{ __('public/features.testimonials_kicker') }}</p>
            <h2 id="tl-testimonials-heading">{{ __('public/features.testimonials_heading') }}</h2>
        </div>

        <div
            class="tl-testimonials"
            data-testimonials-carousel
            role="region"
            aria-roledescription="carousel"
            aria-label="{{ __('public/features.testimonials_aria_label') }}"
        >
            <div class="tl-testimonials__viewport">
                <div class="tl-testimonials__track">
                    @foreach ([1, 2] as $set)
                        <div class="tl-testimonials__set" @if ($set === 2) aria-hidden="true" @endif>
                            @foreach ($homeTestimonials as $quote)
                                <blockquote class="tl-testimonial-card">
                                    <div class="tl-testimonial-card__stars" aria-label="{{ __('public/features.testimonial_rating_aria_label') }}">
                                        @for ($i = 0; $i < 5; $i++)
                                            <x-heroicon-s-star class="tl-testimonial-card__star" width="16" height="16" aria-hidden="true" />
                                        @endfor
                                    </div>
                                    <p class="tl-testimonial-card__quote">{{ $quote }}</p>
                                </blockquote>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- ========================================================
         PLANS — rendered by the plans partial; id="plans" lives there
         ======================================================== --}}
    @include('partials.public-subscription-plans', ['plansPreview' => $plansPreview ?? ['periods' => [], 'plans' => []]])

    {{-- ========================================================
         GETTING STARTED — provisioned onboarding sequence
         ======================================================== --}}
    <section class="tl-section tl-section--getting-started" id="getting-started" aria-labelledby="tl-getting-started-heading">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">{{ __('public/features.getting_started_kicker') }}</p>
            <h2 id="tl-getting-started-heading">{{ __('public/features.getting_started_heading') }}</h2>
            <p class="tl-section__lead">
                {{ __('public/features.getting_started_lead') }}
            </p>
        </div>

        <div class="tl-start-steps">
            <article class="tl-start-step" data-reveal>
                <span class="tl-start-step__badge" aria-hidden="true">{{ __('public/features.step_1_number') }}</span>
                <div class="tl-start-step__copy">
                    <h3>{{ __('public/features.step_contact_title') }}</h3>
                    <p>{{ __('public/features.step_contact_copy') }}</p>
                </div>
            </article>

            <article class="tl-start-step" data-reveal>
                <span class="tl-start-step__badge tl-start-step__badge--green" aria-hidden="true">{{ __('public/features.step_2_number') }}</span>
                <div class="tl-start-step__copy">
                    <h3>{{ __('public/features.step_activate_title') }}</h3>
                    <p>{{ __('public/features.step_activate_copy') }}</p>
                </div>
            </article>

            <article class="tl-start-step" data-reveal>
                <span class="tl-start-step__badge" aria-hidden="true">{{ __('public/features.step_3_number') }}</span>
                <div class="tl-start-step__copy">
                    <h3>{{ __('public/features.step_manage_title') }}</h3>
                    <p>{{ __('public/features.step_manage_copy') }}</p>
                </div>
            </article>
        </div>

        <div class="tl-start-actions tl-reveal tl-reveal--stagger-2">
            <a href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}" class="tl-btn tl-btn--primary">
                <span>{{ __('public/features.getting_started_cta') }}</span>
                <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
            </a>
        </div>
    </section>

    {{-- ========================================================
         FINAL CTA
         ======================================================== --}}
    <section class="tl-section tl-section--cta" aria-labelledby="tl-cta-heading">
        <div class="tl-cta tl-reveal">
            <div class="tl-cta__row">
                <div class="tl-cta__copy">
                    <p class="tl-kicker">{{ __('public/features.final_cta_kicker') }}</p>
                    <h2 id="tl-cta-heading">{{ __('public/features.final_cta_heading') }}</h2>
                    <p class="tl-cta__lead">
                        {!! __('public/features.final_cta_copy') !!}
                    </p>
                </div>
                <div class="tl-cta__actions">
                    <a href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}" class="tl-btn tl-btn--primary tl-cta__btn">
                        <span>{{ __('public/features.final_cta_primary') }}</span>
                        <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary tl-cta__btn">
                        <span>{{ __('public/features.final_cta_secondary') }}</span>
                    </a>
                </div>
            </div>
            <p class="tl-cta__trust">{!! __('public/features.final_cta_trust') !!}</p>
        </div>
    </section>

</main>

@include('partials.public-footer')

@if (file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json')))
    @vite(['resources/js/app.js'])
@endif

@php
    use App\Support\Localization\PublicTranslator;
@endphp

@include('partials.public-i18n-script', [
    'extraI18n' => [
        'billingOneMonth' => PublicTranslator::trans('public/features.billing_one_month'),
        'billingMonths' => PublicTranslator::trans('public/features.billing_months'),
        'contactUs' => PublicTranslator::trans('public/features.contact_us'),
        'notOffered' => PublicTranslator::trans('public/features.not_offered'),
        'planNotAvailable' => PublicTranslator::trans('public/features.plan_not_available', ['period' => ':period']),
        'pricePerMonth' => PublicTranslator::trans('public/features.price_per_month'),
        'activeDiscount' => PublicTranslator::trans('public/features.active_discount_aria_label'),
        'joinWaitingList' => PublicTranslator::trans('public/waitlist.join_cta'),
        'closeConfirmation' => PublicTranslator::trans('public/waitlist.close_confirmation'),
        'waitlistConfirmed' => PublicTranslator::trans('public/waitlist.confirmed_kicker'),
        'waitlistConfirmedCopy' => PublicTranslator::trans('public/waitlist.confirmed_copy'),
        'gotIt' => PublicTranslator::trans('public/waitlist.got_it'),
        'successHeadlineNamed' => PublicTranslator::trans('public/waitlist.success_headline_named', ['name' => ':name']),
        'successHeadline' => PublicTranslator::trans('public/waitlist.success_headline'),
        'submitting' => PublicTranslator::trans('public/waitlist.submitting'),
        'validationFullNameRequired' => PublicTranslator::trans('public/waitlist.validation_full_name_required'),
        'validationFullNameMax' => PublicTranslator::trans('public/waitlist.validation_full_name_max', ['max' => ':max']),
        'validationPhoneRequired' => PublicTranslator::trans('public/waitlist.validation_phone_required'),
        'validationPhoneFormat' => PublicTranslator::trans('public/waitlist.validation_phone_format'),
        'validationEmailFormat' => PublicTranslator::trans('public/waitlist.validation_email_format'),
        'sessionExpired' => PublicTranslator::trans('public/waitlist.session_expired'),
        'failureMessage' => PublicTranslator::trans('public/waitlist.failure_message'),
    ],
    'includeFlagSelect' => true,
])

{{-- Single vanilla-JS file: billing-period toggle + IntersectionObserver scroll reveal --}}
<script defer src="{{ asset('js/public-home.js') }}"></script>

</body>
</html>
