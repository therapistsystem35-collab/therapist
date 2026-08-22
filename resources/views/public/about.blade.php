<!DOCTYPE html>
<html lang="{{ __('public/about.html_lang') }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A1F2E">
    <title>{!! __('public/about.meta_title') !!}</title>
    @include('partials.favicon')
    <meta
        name="description"
        content="{!! __('public/about.meta_description') !!}"
    >
    @php
        $publicAboutUrl = url('/'.($locale ?? 'en').'/about');
        $ogLocale = ($locale ?? 'en') === 'ar' ? 'ar_SA' : 'en_US';
    @endphp
    <meta property="og:type" content="website">
    <meta property="og:title" content="{!! __('public/about.og_title') !!}">
    <meta
        property="og:description"
        content="{!! __('public/about.og_description') !!}"
    >
    <meta property="og:url" content="{{ $publicAboutUrl }}">
    <meta property="og:locale" content="{{ $ogLocale }}">
    <meta property="og:image" content="https://theralink.cloud/Images/homepage.webp">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{!! __('public/about.twitter_title') !!}">
    <meta name="twitter:description" content="{!! __('public/about.twitter_description') !!}">
    <meta name="twitter:image" content="https://theralink.cloud/Images/homepage.webp">
    <link rel="canonical" href="{{ $publicAboutUrl }}">
    <link rel="alternate" hreflang="en" href="{{ url('/en/about') }}">
    <link rel="alternate" hreflang="ar" href="{{ url('/ar/about') }}">
    <link rel="alternate" hreflang="x-default" href="{{ url('/en/about') }}">
    <script type="application/ld+json" nonce="{{ $cspNonce }}">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": "TheraLink",
        "url": "https://theralink.cloud",
        "logo": "https://theralink.cloud/Images/Logo-dashboards.webp",
        {{-- add verified social/profile URLs here --}}
        "sameAs": []
    }
    </script>
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/about.css') }}">
</head>
<body class="tl-about-page">
    @include('partials.public-nav')

    <main id="main-content" class="tl-main tl-about-main" tabindex="-1">
        {{-- 1. Hero — dark gradient band + connected diagram --}}
        <section class="tl-about-hero" aria-labelledby="about-hero-heading">
            <div class="tl-about-container tl-about-hero__grid">
                <div class="tl-about-hero__copy">
                    <p class="tl-about-eyebrow">{!! __('public/about.eyebrow') !!}</p>
                    <h1 id="about-hero-heading">{{ __('public/about.hero_heading') }}</h1>
                    <p class="tl-about-hero__lead">
                        {!! __('public/about.hero_lead') !!}
                    </p>
                    <p class="tl-about-availability">
                        <span class="tl-about-availability__dot" aria-hidden="true"></span>
                        {{ __('public/about.availability_copy') }}
                    </p>
                    <div class="tl-about-actions">
                        <a href="{{ route('public.home', ['locale' => $locale]) }}#problem-solution" class="tl-btn tl-btn--primary">{{ __('public/about.cta_explore_platform') }}</a>
                        <a href="{{ route('contact.show', ['locale' => $locale]) }}" class="tl-btn tl-btn--secondary">{{ __('public/nav.contact') }}</a>
                    </div>
                </div>

                <div
                    class="tl-connection-map"
                    role="img"
                    aria-label="{{ __('public/about.connection_map_aria_label') }}"
                >
                    <svg
                        class="tl-connection-map__paths"
                        viewBox="0 0 620 554"
                        preserveAspectRatio="xMidYMid meet"
                        aria-hidden="true"
                        focusable="false"
                    >
                        <defs>
                            <linearGradient id="about-connection-gradient" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0" stop-color="#207FBF" />
                                <stop offset="1" stop-color="#4CAF93" />
                            </linearGradient>
                        </defs>
                        {{-- Hub-to-node connectors (coords match 1.12 aspect-ratio + CSS node positions) --}}
                        <path class="tl-connection-map__connector" d="M248 221.8 C215.7 166.2 176.5 131.3 117.6 105.6" />
                        <path class="tl-connection-map__connector" d="M310 194 C330 163.8 330 137.8 310 107.6" />
                        <path class="tl-connection-map__connector" d="M393 277 C431.9 297 465.3 297 504.2 277" />
                        <path class="tl-connection-map__connector" d="M372 332.2 C404.3 387.8 443.5 422.7 502.4 448.4" />
                        <path class="tl-connection-map__connector" d="M310 360 C290 393.6 290 422.4 310 456" />
                        <path class="tl-connection-map__connector" d="M227 277 C188.1 257 154.7 257 115.8 277" />
                        <circle class="tl-connection-map__endpoint" cx="117.6" cy="105.6" r="4.5" />
                        <circle class="tl-connection-map__endpoint" cx="310" cy="107.6" r="4.5" />
                        <circle class="tl-connection-map__endpoint" cx="504.2" cy="277" r="4.5" />
                        <circle class="tl-connection-map__endpoint" cx="502.4" cy="448.4" r="4.5" />
                        <circle class="tl-connection-map__endpoint" cx="310" cy="456" r="4.5" />
                        <circle class="tl-connection-map__endpoint" cx="115.8" cy="277" r="4.5" />
                    </svg>

                    <div class="tl-connection-map__node tl-connection-map__node--person tl-connection-map__node--patient" aria-hidden="true">
                        <x-heroicon-o-user class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('public/about.map_patient') }}</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--person tl-connection-map__node--therapist" aria-hidden="true">
                        <x-heroicon-o-user-circle class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('public/about.map_therapist') }}</span>
                    </div>
                    <div class="tl-connection-map__hub" aria-hidden="true">
                        <img class="tl-connection-map__hub-logo" src="{{ asset('Images/Logo-dashboards.webp') }}" alt="{{ __('public/nav.logo_alt') }}" decoding="async">
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--appointments" aria-hidden="true">
                        <x-heroicon-o-calendar-days class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('public/about.map_appointments') }}</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--records" aria-hidden="true">
                        <x-heroicon-o-identification class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('public/about.map_records') }}</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--sessions" aria-hidden="true">
                        <x-heroicon-o-clipboard-document-list class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('public/about.map_sessions') }}</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--reports" aria-hidden="true">
                        <x-heroicon-o-document-chart-bar class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('public/about.map_reports') }}</span>
                    </div>
                </div>
            </div>
        </section>

        {{-- 2. Features — sticky-note grid --}}
        <section id="capabilities" class="tl-about-section tl-about-capabilities" aria-labelledby="about-capabilities-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">{!! __('public/about.capabilities_eyebrow') !!}</p>
                    <h2 id="about-capabilities-heading">{{ __('public/about.capabilities_heading') }}</h2>
                </div>

                <div class="tl-about-sticky-grid">
                    <article class="tl-about-sticky tl-about-sticky--1">
                        <h3>{{ __('public/about.capability_1_title') }}</h3>
                        <p>{{ __('public/about.capability_1_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--2">
                        <h3>{{ __('public/about.capability_2_title') }}</h3>
                        <p>{{ __('public/about.capability_2_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--3">
                        <h3>{{ __('public/about.capability_3_title') }}</h3>
                        <p>{{ __('public/about.capability_3_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--4">
                        <h3>{{ __('public/about.capability_4_title') }}</h3>
                        <p>{{ __('public/about.capability_4_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--5">
                        <h3>{{ __('public/about.capability_5_title') }}</h3>
                        <p>{{ __('public/about.capability_5_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--6">
                        <h3>{{ __('public/about.capability_6_title') }}</h3>
                        <p>{{ __('public/about.capability_6_copy') }}</p>
                    </article>
                </div>
            </div>
        </section>

        {{-- 3. Trust — light blue tint; consolidated privacy / responsibility --}}
        <section class="tl-about-section tl-about-trust" aria-labelledby="about-trust-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">{{ __('public/about.trust_eyebrow') }}</p>
                    <h2 id="about-trust-heading">{{ __('public/about.trust_heading') }}</h2>
                    <p class="tl-about-section-heading__lead">
                        {!! __('public/about.trust_lead') !!}
                    </p>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three tl-about-trust__cards">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-shield-check class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('public/about.trust_1_title') }}</h3>
                        <p>{{ __('public/about.trust_1_copy') }}</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-list-bullet class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('public/about.trust_2_title') }}</h3>
                        <p>{{ __('public/about.trust_2_copy') }}</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-document-check class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('public/about.trust_3_title') }}</h3>
                        <p>{{ __('public/about.trust_3_copy') }}</p>
                    </article>
                </div>
            </div>
        </section>

        {{-- 4. Who it's for — white; audience + availability --}}
        <section class="tl-about-section tl-about-audience" aria-labelledby="about-audience-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">{{ __('public/about.audience_eyebrow') }}</p>
                    <h2 id="about-audience-heading">{{ __('public/about.audience_heading') }}</h2>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three tl-about-audience__cards">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-user class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('public/about.audience_1_title') }}</h3>
                        <p>{{ __('public/about.audience_1_copy') }}</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-building-office-2 class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('public/about.audience_2_title') }}</h3>
                        <p>{{ __('public/about.audience_2_copy') }}</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-user-group class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('public/about.audience_3_title') }}</h3>
                        <p>{{ __('public/about.audience_3_copy') }}</p>
                    </article>
                </div>

                <p class="tl-about-audience__note">
                    <span>{{ __('public/about.availability_label') }}</span>
                    {{ __('public/about.availability_note') }}
                </p>
            </div>
        </section>

        {{-- 5. CTA — kept as-is --}}
        <section class="tl-about-section tl-about-final" aria-labelledby="about-final-heading">
            <div class="tl-about-container">
                <div class="tl-about-final__panel">
                    <div class="tl-about-final__connector" aria-hidden="true">
                        <span></span>
                        <span></span>
                    </div>
                    <div class="tl-about-final__copy">
                        <p class="tl-about-eyebrow">{{ __('public/about.final_eyebrow') }}</p>
                        <h2 id="about-final-heading">{!! __('public/about.final_heading') !!}</h2>
                        <p>
                            {!! __('public/about.final_copy') !!}
                        </p>
                    </div>
                    <div class="tl-about-actions tl-about-final__actions">
                        <a href="{{ route('contact.show', ['locale' => $locale]) }}" class="tl-btn tl-btn--primary">{{ __('public/nav.contact') }}</a>
                        <a href="{{ route('public.home', ['locale' => $locale]) }}" class="tl-btn tl-btn--secondary">{{ __('public/nav.back_to_home') }}</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    @include('partials.public-footer')

    @include('partials.public-i18n-script')
</body>
</html>
