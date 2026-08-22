<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FAFBFD">
    <title>Physiotherapy Practice Management Software | TheraLink</title>
    <meta
        name="description"
        content="Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace."
    >

    {{-- Canonical + Open Graph --}}
    <link rel="canonical" href="https://theralink.cloud/home">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Physiotherapy Practice Management Software | TheraLink">
    <meta property="og:description" content="Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace.">
    <meta property="og:url" content="https://theralink.cloud/home">
    <meta property="og:image" content="https://theralink.cloud/Images/homepage.png">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Physiotherapy Practice Management Software | TheraLink">
    <meta name="twitter:description" content="Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace.">
    <meta name="twitter:image" content="https://theralink.cloud/Images/homepage.png">

    {{-- Favicon --}}
    @include('partials.favicon')

    {{-- Manrope — self-hosted WOFF2, single face for headings + body. --}}
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>

    {{-- Hero lifestyle scene — LCP candidate on homepage. --}}
    <link rel="preload" href="{{ asset('Images/homepage.png') }}" as="image" type="image/png">

    {{-- Feature wheel previews — above-the-fold showcase screenshots. --}}
    <link rel="preload" href="{{ asset('Images/spin-images/patient records.png') }}" as="image" type="image/png">
    <link rel="preload" href="{{ asset('Images/spin-images/appointment.png') }}" as="image" type="image/png">
    <link rel="preload" href="{{ asset('Images/spin-images/cases and sessions.png') }}" as="image" type="image/png">
    <link rel="preload" href="{{ asset('Images/spin-images/exercises.png') }}" as="image" type="image/png">
    <link rel="preload" href="{{ asset('Images/spin-images/patient-file.png') }}" as="image" type="image/png">
    <link rel="preload" href="{{ asset('Images/spin-images/whatsapp.png') }}" as="image" type="image/png">
    <link rel="preload" href="{{ asset('Images/spin-images/analysis.png') }}" as="image" type="image/png">
    <link rel="preload" href="{{ asset('Images/spin-images/income.png') }}" as="image" type="image/png">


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
        "name": "TheraLink",
        "url": "https://theralink.cloud/home",
        "description": "Physiotherapy practice management software that organises patient records, appointments, sessions, and progress in one connected workspace.",
        "applicationCategory": "MedicalApplication",
        "operatingSystem": "Web",
        "inLanguage": "en"
    }
    </script>
    <script type="application/ld+json" nonce="{{ $cspNonce }}">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": "TheraLink",
        "url": "https://theralink.cloud",
        "logo": "https://theralink.cloud/Images/Logo-dashboards.png",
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
            'title' => 'Appointments',
            'copy' => 'Stay on top of your schedule and never miss a session.',
            'icon' => 'heroicon-o-calendar-days',
            'tone' => 'blue',
        ],
        [
            'slug' => 'whatsapp',
            'title' => 'WhatsApp Reminders',
            'copy' => 'Send automatic reminders and keep patients engaged.',
            'icon_asset' => 'Images/icons/whatsapp.svg',
            'tone' => 'green',
        ],
        [
            'slug' => 'session-notes',
            'title' => 'Session Notes',
            'copy' => 'Capture notes and plan better care, every time.',
            'icon' => 'heroicon-o-clipboard-document-list',
            'tone' => 'blue',
        ],
        [
            'slug' => 'patient-records',
            'title' => 'Patient Records',
            'copy' => 'All patient information organized and accessible.',
            'icon' => 'heroicon-o-user-group',
            'tone' => 'green',
        ],
        [
            'slug' => 'progress',
            'title' => 'Progress Tracking',
            'copy' => 'Track outcomes and celebrate every win with your patients.',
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
            src="{{ asset('Images/homepage.png') }}"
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
                <span class="tl-ph-hero__eyebrow-line">Connecting therapists and patients</span>
                <span class="tl-ph-hero__eyebrow-line tl-ph-hero__eyebrow-line--accent">Through organized care.</span>
            </p>

            <h1 id="tl-ph-hero-heading" class="tl-ph-hero__heading" data-hero-animate>
                <span class="tl-ph-hero__heading-line">More time for care.</span>
                <span class="tl-ph-hero__heading-line tl-ph-hero__heading-line--accent">Less time for admin.</span>
            </h1>

            <p class="tl-ph-hero__support" data-hero-animate>
                TheraLink helps therapists organize appointments, capture notes, and manage patient care&mdash;so you can focus on what matters most.
            </p>

            <div class="tl-ph-hero__actions" data-hero-animate>
                <a href="{{ url('/contact') }}" class="tl-btn tl-ph-hero__cta tl-ph-hero__cta--primary">
                    Start free trial
                    <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                </a>
                <a href="#features" class="tl-btn tl-ph-hero__cta tl-ph-hero__cta--ghost">
                    Explore features
                </a>
            </div>
        </div>

        {{-- Feature cards + connector chain over the image's right/subject side --}}
        <div class="tl-ph-hero__scene" aria-hidden="true">
            <div class="tl-ph-hero__visual">
                <div class="tl-ph-hero__mobile-photo">
                    <img
                        class="tl-ph-hero__mobile-photo-image"
                        src="{{ asset('Images/homepage.png') }}"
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
                'title' => 'Patient records',
                'copy' => 'Identity, history, medications, notes, and documents in one clinical folder per patient.',
                'icon' => 'heroicon-o-user-group',
                'image' => 'patient records.png',
            ],
            [
                'slug' => 'appointments',
                'title' => 'Appointment calendar',
                'copy' => 'Month, week, and day views linked to patients and cases — including walk-ins and reschedules.',
                'icon' => 'heroicon-o-calendar-days',
                'image' => 'appointment.png',
            ],
            [
                'slug' => 'cases-sessions',
                'title' => 'Cases & sessions',
                'copy' => 'Track each rehab episode with visit notes, pain scores, exercises, and a body pain map.',
                'icon' => 'heroicon-o-clipboard-document-list',
                'image' => 'cases and sessions.png',
            ],
            [
                'slug' => 'exercises',
                'title' => 'Exercise library',
                'copy' => 'Shared catalog plus your private exercises — attach sets and reps straight to the session.',
                'icon' => 'heroicon-o-heart',
                'image' => 'exercises.png',
            ],
            [
                'slug' => 'templates',
                'title' => 'Clinical templates',
                'copy' => 'Reusable assessment forms filled against the patient or case — less reinventing paperwork.',
                'icon' => 'heroicon-o-document-text',
                'image' => 'patient-file.png',
            ],
            [
                'slug' => 'reminders',
                'title' => 'WhatsApp reminders',
                'copy' => 'Automatic patient reminders before visits so follow-ups do not slip through.',
                'icon' => 'heroicon-o-bell-alert',
                'image' => 'whatsapp.png',
            ],
            [
                'slug' => 'analytics',
                'title' => 'Practice analytics',
                'copy' => 'Sessions, cases, peak hours, body areas, and inactive patients — scoped to your practice.',
                'icon' => 'heroicon-o-chart-bar',
                'image' => 'analysis.png',
            ],
            [
                'slug' => 'income',
                'title' => 'Income tracking',
                'copy' => 'Log session fees and expenses, see net profit, and export statements when you need them.',
                'icon' => 'heroicon-o-banknotes',
                'image' => 'income.png',
            ],
        ];
    @endphp

    <section class="tl-section tl-section--features" id="features" aria-labelledby="tl-features-heading">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">Key features</p>
            <h2 id="tl-features-heading">Everything your practice needs in one workspace.</h2>
        </div>

        <div
            class="tl-feature-showcase"
            data-feature-showcase
            data-feature-count="{{ count($homeFeatures) }}"
            data-reveal
        >
            <div class="tl-wheel" aria-label="Feature spinner">
                <span class="tl-wheel__pointer" aria-hidden="true"></span>

                <div class="tl-wheel__viewport" data-wheel-viewport>
                    {{-- Decorative disc only — spokes are siblings so they can orbit without canceling rotation. --}}
                    <div class="tl-wheel__disc" data-wheel-disc aria-hidden="true">
                        <span class="tl-wheel__ring"></span>
                        <span class="tl-wheel__ring tl-wheel__ring--inner"></span>
                    </div>

                    <div class="tl-wheel__hub">
                        <button type="button" class="tl-wheel__spin" data-wheel-spin aria-label="Spin the feature wheel">
                            <span class="tl-wheel__spin-kicker">Spin</span>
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
                    <p class="tl-wheel__mobile-caption-kicker">Selected feature</p>
                    <h3 class="tl-wheel__mobile-caption-title" data-feature-mobile-title>{{ $homeFeatures[0]['title'] }}</h3>
                    <p class="tl-wheel__mobile-caption-copy" data-feature-mobile-copy>{{ $homeFeatures[0]['copy'] }}</p>
                </div>

                <p class="tl-wheel__hint">Drag the wheel, click a spoke, or hit Spin</p>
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
                                    alt="{{ $feature['title'] }} in TheraLink"
                                    width="1600"
                                    height="900"
                                    loading="eager"
                                    decoding="sync"
                                >
                            @else
                                <div
                                    class="tl-feature-showcase__placeholder"
                                    role="img"
                                    aria-label="{{ $feature['title'] }} screenshot placeholder"
                                >
                                    <span class="tl-feature-showcase__placeholder-icon" aria-hidden="true">
                                        <x-dynamic-component :component="$feature['icon']" class="tl-home-icon" width="28" height="28" />
                                    </span>
                                    <span class="tl-feature-showcase__placeholder-label">Add screenshot</span>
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
            <p class="tl-kicker">Problem &rarr; Solution</p>
            <h2 id="tl-bridge-heading">Care falls apart when the practice lives in fragments.</h2>
        </div>

        <div class="tl-swap" data-reveal>
            <div class="tl-swap__legend" aria-hidden="true">
                <span class="tl-swap__legend-from">Before</span>
                <span class="tl-swap__legend-gap"></span>
                <span class="tl-swap__legend-to">With TheraLink</span>
            </div>

            <ul class="tl-swap__list">
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">Before</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-folder-open class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Patient information scattered everywhere</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">With TheraLink</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-folder class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Patient records in one place</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">Before</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-calendar-days class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Manual appointment management</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">With TheraLink</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-calendar class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Appointments tied to the clinical file</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">Before</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-chart-bar class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Difficult treatment and progress tracking</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">With TheraLink</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-presentation-chart-line class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Progress tracked from work already logged</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">Before</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-clipboard-document-list class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Too much paperwork</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">With TheraLink</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-document-check class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Notes and reports without the paperwork pile</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">Before</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-bell-alert class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Forgetting follow-ups</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">With TheraLink</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-bell class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Follow-ups that stay on schedule</span>
                    </div>
                </li>
                <li class="tl-swap__row">
                    <div class="tl-swap__from">
                        <span class="tl-swap__tag tl-swap__tag--from">Before</span>
                        <span class="tl-swap__icon tl-swap__icon--from" aria-hidden="true">
                            <x-heroicon-o-clock class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>Spending time on administration instead of patients</span>
                    </div>
                    <span class="tl-swap__arrow" aria-hidden="true">
                        <x-heroicon-m-arrow-right class="tl-home-icon" width="16" height="16" />
                    </span>
                    <div class="tl-swap__to">
                        <span class="tl-swap__tag tl-swap__tag--to">With TheraLink</span>
                        <span class="tl-swap__icon tl-swap__icon--to" aria-hidden="true">
                            <x-heroicon-o-heart class="tl-home-icon" width="18" height="18" />
                        </span>
                        <span>More chair-side time, less admin</span>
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
            'Appointments, notes, and progress finally live in one place. Less chasing files, more time with patients.',
            'Patient invites over WhatsApp just work. The portal stays simple — they see what they need, nothing extra.',
            'Session history is easy to find when I write reports. I stop digging through folders every week.',
            'The calendar and clinical record stay connected. Fewer no-shows, clearer follow-ups.',
            'We onboarded quickly and the workspace feels built for physiotherapy, not a generic clinic tool.',
            'Plans and exercises stay with the patient record. Handoffs between therapists are much cleaner.',
        ];
    @endphp

    <section class="tl-section tl-section--trust" id="testimonials" aria-labelledby="tl-testimonials-heading">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">Testimonials</p>
            <h2 id="tl-testimonials-heading">What practices say about TheraLink.</h2>
        </div>

        <div
            class="tl-testimonials"
            data-testimonials-carousel
            role="region"
            aria-roledescription="carousel"
            aria-label="Practice testimonials"
        >
            <div class="tl-testimonials__viewport">
                <div class="tl-testimonials__track">
                    @foreach ([1, 2] as $set)
                        <div class="tl-testimonials__set" @if ($set === 2) aria-hidden="true" @endif>
                            @foreach ($homeTestimonials as $quote)
                                <blockquote class="tl-testimonial-card">
                                    <div class="tl-testimonial-card__stars" aria-label="5 out of 5 stars">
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
            <p class="tl-kicker">Getting started</p>
            <h2 id="tl-getting-started-heading">Start with a guided setup.</h2>
            <p class="tl-section__lead">
                Tell us about your practice, and we will provision the workspace before your first login.
            </p>
        </div>

        <div class="tl-start-steps">
            <article class="tl-start-step" data-reveal>
                <span class="tl-start-step__badge" aria-hidden="true">1</span>
                <div class="tl-start-step__copy">
                    <h3>Contact Us</h3>
                    <p>Send a short enquiry so our team can confirm fit and prepare your clinic account.</p>
                </div>
            </article>

            <article class="tl-start-step" data-reveal>
                <span class="tl-start-step__badge tl-start-step__badge--green" aria-hidden="true">2</span>
                <div class="tl-start-step__copy">
                    <h3>Activate Your Account</h3>
                    <p>When setup is ready, use your activation link to set a password and sign in.</p>
                </div>
            </article>

            <article class="tl-start-step" data-reveal>
                <span class="tl-start-step__badge" aria-hidden="true">3</span>
                <div class="tl-start-step__copy">
                    <h3>Manage Your Patients</h3>
                    <p>Add patients, schedule sessions, and keep daily practice work in one workspace.</p>
                </div>
            </article>
        </div>

        <div class="tl-start-actions tl-reveal tl-reveal--stagger-2">
            <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary">
                <span>Contact Us</span>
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
                    <p class="tl-kicker">By invitation</p>
                    <h2 id="tl-cta-heading">Set up your practice workspace.</h2>
                    <p class="tl-cta__lead">
                        We onboard a small number of practices at a time and configure each workspace personally.
                        Tell us about yours — we&rsquo;ll take it from there.
                    </p>
                </div>
                <div class="tl-cta__actions">
                    <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary tl-cta__btn">
                        <span>Request access</span>
                        <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary tl-cta__btn">
                        <span>Sign in</span>
                    </a>
                </div>
            </div>
            <p class="tl-cta__trust">Encrypted records &middot; Built for therapists worldwide</p>
        </div>
    </section>

</main>

@include('partials.public-footer')

@if (file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json')))
    @vite(['resources/js/app.js'])
@endif

<script defer src="{{ asset('js/shared/flag-searchable-select.js') }}"></script>

{{-- Single vanilla-JS file: billing-period toggle + IntersectionObserver scroll reveal --}}
<script defer src="{{ asset('js/public-home.js') }}"></script>

</body>
</html>
