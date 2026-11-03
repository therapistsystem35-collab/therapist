<!DOCTYPE html>
<html lang="{{ __('marketing.about.html_lang') }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('public.partials.site-verification')
    <meta name="theme-color" content="#0A1F2E">
    <title>{{ __('marketing.about.meta_title') }}</title>
    @include('partials.favicon')
    <meta
        name="description"
        content="{{ __('marketing.about.meta_description') }}"
    >
    @php
        $publicAboutUrl = url('/'.($locale ?? 'en').'/about');
        $ogLocale = ($locale ?? 'en') === 'ar' ? 'ar_SA' : 'en_US';
    @endphp
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ __('marketing.about.og_title') }}">
    <meta
        property="og:description"
        content="{{ __('marketing.about.og_description') }}"
    >
    <meta property="og:url" content="{{ $publicAboutUrl }}">
    <meta property="og:locale" content="{{ $ogLocale }}">
    <meta property="og:locale:alternate" content="{{ ($locale ?? 'en') === 'ar' ? 'en_US' : 'ar_SA' }}">
    <meta property="og:site_name" content="{{ config('app.name', 'TheraLink') }}">
    <meta property="og:image" content="{{ asset('Images/homepage.webp') }}">
    <meta property="og:image:width" content="1672">
    <meta property="og:image:height" content="941">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ __('marketing.about.twitter_title') }}">
    <meta name="twitter:description" content="{{ __('marketing.about.twitter_description') }}">
    <meta name="twitter:image" content="{{ asset('Images/homepage.webp') }}">
    <link rel="canonical" href="{{ $publicAboutUrl }}">
    <link rel="alternate" hreflang="en" href="{{ url('/en/about') }}">
    <link rel="alternate" hreflang="ar" href="{{ url('/ar/about') }}">
    <link rel="alternate" hreflang="x-default" href="{{ url('/en/about') }}">
    @include('public.partials.organization-json-ld')
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/site/home.css') }}?v={{ filemtime(public_path('css/site/home.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/site/about.css') }}?v={{ filemtime(public_path('css/site/about.css')) }}">
</head>
<body class="tl-about-page">
    @include('partials.public-nav')

    <main id="main-content" class="tl-main tl-about-main" tabindex="-1">
        {{-- 1. Hero — dark gradient band + connected diagram --}}
        <section class="tl-about-hero" aria-labelledby="about-hero-heading">
            <div class="tl-about-container tl-about-hero__grid">
                <div class="tl-about-hero__copy">
                    <p class="tl-about-eyebrow">{!! __('marketing.about.eyebrow') !!}</p>
                    <h1 id="about-hero-heading">{{ __('marketing.about.hero_heading') }}</h1>
                    <p class="tl-about-hero__lead">
                        {!! __('marketing.about.hero_lead') !!}
                    </p>
                    <p class="tl-about-availability">
                        <span class="tl-about-availability__dot" aria-hidden="true"></span>
                        {{ __('marketing.about.availability_copy') }}
                    </p>
                    <div class="tl-about-actions">
                        <a href="{{ route('public.home', ['locale' => $locale]) }}#problem-solution" class="tl-btn tl-btn--primary">{{ __('marketing.about.cta_explore_platform') }}</a>
                        <a href="{{ route('contact.show', ['locale' => $locale]) }}" class="tl-btn tl-btn--secondary">{{ __('site.nav.contact') }}</a>
                    </div>
                </div>

                <div
                    class="tl-connection-map"
                    role="img"
                    aria-label="{{ __('marketing.about.connection_map_aria_label') }}"
                    data-connection-map
                >
                    <svg
                        class="tl-connection-map__paths"
                        aria-hidden="true"
                        focusable="false"
                        data-connection-svg
                    >
                        <defs>
                            <linearGradient id="about-connection-gradient" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0" stop-color="#207FBF" />
                                <stop offset="1" stop-color="#4CAF93" />
                            </linearGradient>
                        </defs>
                        <g data-connection-lines></g>
                        <g data-connection-ends></g>
                    </svg>

                    <div class="tl-connection-map__node tl-connection-map__node--person tl-connection-map__node--patient" data-connection-node aria-hidden="true">
                        <x-heroicon-o-user class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('marketing.about.map_patient') }}</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--person tl-connection-map__node--therapist" data-connection-node aria-hidden="true">
                        <x-heroicon-o-user-circle class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('marketing.about.map_therapist') }}</span>
                    </div>
                    <div class="tl-connection-map__hub" data-connection-hub aria-hidden="true">
                        <img class="tl-connection-map__hub-logo" src="{{ asset('Images/Logo-dashboards.webp') }}" alt="{{ __('site.nav.logo_alt') }}" decoding="async">
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--appointments" data-connection-node aria-hidden="true">
                        <x-heroicon-o-calendar-days class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('marketing.about.map_appointments') }}</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--records" data-connection-node aria-hidden="true">
                        <x-heroicon-o-identification class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('marketing.about.map_records') }}</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--sessions" data-connection-node aria-hidden="true">
                        <x-heroicon-o-clipboard-document-list class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('marketing.about.map_sessions') }}</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--reports" data-connection-node aria-hidden="true">
                        <x-heroicon-o-document-chart-bar class="tl-about-icon" width="24" height="24" />
                        <span>{{ __('marketing.about.map_reports') }}</span>
                    </div>
                </div>
            </div>
        </section>

        {{-- 2. Features — sticky-note grid --}}
        <section id="capabilities" class="tl-about-section tl-about-capabilities" aria-labelledby="about-capabilities-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">{!! __('marketing.about.capabilities_eyebrow') !!}</p>
                    <h2 id="about-capabilities-heading">{{ __('marketing.about.capabilities_heading') }}</h2>
                </div>

                <div class="tl-about-sticky-grid">
                    <article class="tl-about-sticky tl-about-sticky--1">
                        <h3>{{ __('marketing.about.capability_1_title') }}</h3>
                        <p>{{ __('marketing.about.capability_1_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--2">
                        <h3>{{ __('marketing.about.capability_2_title') }}</h3>
                        <p>{{ __('marketing.about.capability_2_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--3">
                        <h3>{{ __('marketing.about.capability_3_title') }}</h3>
                        <p>{{ __('marketing.about.capability_3_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--4">
                        <h3>{{ __('marketing.about.capability_4_title') }}</h3>
                        <p>{{ __('marketing.about.capability_4_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--5">
                        <h3>{{ __('marketing.about.capability_5_title') }}</h3>
                        <p>{{ __('marketing.about.capability_5_copy') }}</p>
                    </article>
                    <article class="tl-about-sticky tl-about-sticky--6">
                        <h3>{{ __('marketing.about.capability_6_title') }}</h3>
                        <p>{{ __('marketing.about.capability_6_copy') }}</p>
                    </article>
                </div>
            </div>
        </section>

        {{-- 3. Trust — light blue tint; consolidated privacy / responsibility --}}
        <section class="tl-about-section tl-about-trust" aria-labelledby="about-trust-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">{{ __('marketing.about.trust_eyebrow') }}</p>
                    <h2 id="about-trust-heading">{{ __('marketing.about.trust_heading') }}</h2>
                    <p class="tl-about-section-heading__lead">
                        {!! __('marketing.about.trust_lead') !!}
                    </p>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three tl-about-trust__cards">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-shield-check class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.about.trust_1_title') }}</h3>
                        <p>{{ __('marketing.about.trust_1_copy') }}</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-list-bullet class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.about.trust_2_title') }}</h3>
                        <p>{{ __('marketing.about.trust_2_copy') }}</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-document-check class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.about.trust_3_title') }}</h3>
                        <p>{{ __('marketing.about.trust_3_copy') }}</p>
                    </article>
                </div>
            </div>
        </section>

        {{-- 4. Who it's for — white; audience + availability --}}
        <section class="tl-about-section tl-about-audience" aria-labelledby="about-audience-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">{{ __('marketing.about.audience_eyebrow') }}</p>
                    <h2 id="about-audience-heading">{{ __('marketing.about.audience_heading') }}</h2>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three tl-about-audience__cards">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-user class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.about.audience_1_title') }}</h3>
                        <p>{{ __('marketing.about.audience_1_copy') }}</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-building-office-2 class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.about.audience_2_title') }}</h3>
                        <p>{{ __('marketing.about.audience_2_copy') }}</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-user-group class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.about.audience_3_title') }}</h3>
                        <p>{{ __('marketing.about.audience_3_copy') }}</p>
                    </article>
                </div>

                <p class="tl-about-audience__note">
                    <span>{{ __('marketing.about.availability_label') }}</span>
                    {{ __('marketing.about.availability_note') }}
                </p>
            </div>
        </section>

        @php
            $aboutFaqItems = collect(range(1, 4))->map(fn (int $index): array => [
                'question' => __('marketing.about.faq_'.$index.'_question'),
                'answer' => __('marketing.about.faq_'.$index.'_answer'),
            ])->all();
        @endphp

        <section class="tl-about-section tl-about-faq" id="faq" aria-labelledby="about-faq-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">{{ __('marketing.about.faq_kicker') }}</p>
                    <h2 id="about-faq-heading">{{ __('marketing.about.faq_heading') }}</h2>
                </div>

                <div class="tl-faq">
                    @foreach ($aboutFaqItems as $faq)
                        <details class="tl-faq__item">
                            <summary class="tl-faq__question">
                                <span>{{ $faq['question'] }}</span>
                                <span class="tl-faq__marker" aria-hidden="true"></span>
                            </summary>
                            <div class="tl-faq__answer">
                                <p>{{ $faq['answer'] }}</p>
                            </div>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        <script type="application/ld+json" nonce="{{ $cspNonce }}">
        {
            "@@context": "https://schema.org",
            "@@type": "FAQPage",
            "mainEntity": [
                @foreach ($aboutFaqItems as $faq)
                {
                    "@@type": "Question",
                    "name": @json($faq['question']),
                    "acceptedAnswer": {
                        "@@type": "Answer",
                        "text": @json($faq['answer'])
                    }
                }@if (! $loop->last),@endif
                @endforeach
            ]
        }
        </script>

        {{-- 5. CTA — kept as-is --}}
        <section class="tl-about-section tl-about-final" aria-labelledby="about-final-heading">
            <div class="tl-about-container">
                <div class="tl-about-final__panel">
                    <div class="tl-about-final__connector" aria-hidden="true">
                        <span></span>
                        <span></span>
                    </div>
                    <div class="tl-about-final__copy">
                        <p class="tl-about-eyebrow">{{ __('marketing.about.final_eyebrow') }}</p>
                        <h2 id="about-final-heading">{!! __('marketing.about.final_heading') !!}</h2>
                        <p>
                            {!! __('marketing.about.final_copy') !!}
                        </p>
                    </div>
                    <div class="tl-about-actions tl-about-final__actions">
                        <a href="{{ route('contact.show', ['locale' => $locale]) }}" class="tl-btn tl-btn--primary">{{ __('site.nav.contact') }}</a>
                        <a href="{{ route('public.home', ['locale' => $locale]) }}" class="tl-btn tl-btn--secondary">{{ __('site.nav.back_to_home') }}</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    @include('partials.public-footer')

    @include('partials.public-i18n-script')
    <script defer src="{{ asset('js/filament/public/about-connection-map.js') }}?v={{ filemtime(public_path('js/filament/public/about-connection-map.js')) }}" nonce="{{ $cspNonce }}"></script>
</body>
</html>
