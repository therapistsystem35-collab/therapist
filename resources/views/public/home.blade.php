<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0B4F8A">
    <title>TheraLink | Connected care for therapy practices</title>
    <meta
        name="description"
        content="TheraLink helps therapy practices organize appointments, patient records, sessions, reports, and progress in one connected workspace. Launching first with physiotherapy."
    >

    {{-- Canonical + Open Graph --}}
    <link rel="canonical" href="{{ url('/home') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="TheraLink | Connected care for therapy practices">
    <meta property="og:description" content="TheraLink helps therapy practices organize appointments, patient records, sessions, reports, and progress in one connected workspace. Launching first with physiotherapy.">
    <meta property="og:url" content="{{ url('/home') }}">

    {{-- Favicon --}}
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    {{-- Fonts --}}
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">

    {{-- Shared nav / footer / .tl-btn tokens from home.css --}}
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">

    {{-- Homepage-specific: hero, sections, plan cards (replaces home-content-theme.css + home-plans.css) --}}
    <link rel="stylesheet" href="{{ asset('css/public-home.css') }}">

    {{-- Inline: add .js-ready to <html> synchronously so CSS can gate hero-reveal and
         data-reveal elements on it. If the deferred public-home.js fails to load, the
         timeout below force-reveals all remaining hidden elements so nothing stays
         permanently invisible. --}}
    <script nonce="{{ $cspNonce }}">
    (function(){
        document.documentElement.classList.add('js-ready');
        setTimeout(function(){
            var h = document.querySelector('.tl-ph-hero');
            if (h && !h.classList.contains('hero-ready')) { h.classList.add('hero-ready'); }
            // Fallback: reveal any data-reveal elements not yet revealed by the observer
            var els = document.querySelectorAll('[data-reveal]:not(.is-revealed)');
            for (var i = 0; i < els.length; i++) { els[i].classList.add('is-revealed'); }
        }, 2000);
    })();
    </script>
</head>
<body>

@include('partials.public-nav')

{{-- ============================================================
     HERO — blue → green gradient with animated mesh + floating orbs
     ============================================================ --}}
<section class="tl-ph-hero" aria-labelledby="tl-ph-hero-heading">

    {{-- Animated background layers: mesh gradient planes + soft blurred orbs.
         aria-hidden so screen readers ignore purely decorative motion. --}}
    <div class="tl-ph-hero__bg" aria-hidden="true">
        <div class="tl-ph-hero__mesh tl-ph-hero__mesh--1"></div>
        <div class="tl-ph-hero__mesh tl-ph-hero__mesh--2"></div>
        <div class="tl-ph-hero__orb tl-ph-hero__orb--1"></div>
        <div class="tl-ph-hero__orb tl-ph-hero__orb--2"></div>
        <div class="tl-ph-hero__orb tl-ph-hero__orb--3"></div>
    </div>

    <div class="tl-ph-hero__inner">
        <p class="tl-kicker tl-ph-hero__kicker" data-hero-animate>For modern therapy practices</p>

        <h1 id="tl-ph-hero-heading" class="tl-ph-hero__heading">
            <span class="tl-ph-hero__headline-line" data-hero-animate>Run your practice.</span>
            <span class="tl-ph-hero__headline-line" data-hero-animate>Keep care connected.</span>
        </h1>

        <p class="tl-ph-hero__support" data-hero-animate>
            TheraLink brings appointments, patient records, sessions, reports, and progress
            into one calm workspace for therapy practices.
        </p>

        <p class="tl-ph-hero__body" data-hero-animate>
            Launching first with physiotherapy, with more therapy disciplines to follow.
        </p>

        <div class="tl-ph-hero__actions" data-hero-animate>
            <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary">Request access</a>
            <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary">Sign in</a>
        </div>
    </div>
</section>

{{-- ============================================================
     QUICK LINKS — destinations strip
     ============================================================ --}}
<nav class="tl-ph-destinations" aria-label="Explore TheraLink">
    <a class="tl-ph-destination" href="{{ url('/policies') }}">
        <span class="tl-ph-destination__kicker">Trust &amp; privacy</span>
        <span class="tl-ph-destination__label">Policies</span>
        <span class="tl-ph-destination__arrow" aria-hidden="true">&rarr;</span>
    </a>
    <a class="tl-ph-destination" href="{{ url('/about') }}">
        <span class="tl-ph-destination__kicker">Our purpose</span>
        <span class="tl-ph-destination__label">About Us</span>
        <span class="tl-ph-destination__arrow" aria-hidden="true">&rarr;</span>
    </a>
    <a class="tl-ph-destination" href="{{ url('/contact') }}">
        <span class="tl-ph-destination__kicker">Let&rsquo;s talk</span>
        <span class="tl-ph-destination__label">Contact</span>
        <span class="tl-ph-destination__arrow" aria-hidden="true">&rarr;</span>
    </a>
</nav>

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
         HOW IT WORKS
         ======================================================== --}}
    <section class="tl-section tl-section--workflow" id="how-it-works">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">How it works</p>
            <h2>One workspace for the whole course of care.</h2>
        </div>

        <div class="tl-steps">
            <article class="tl-step" data-reveal>
                <span class="tl-step__num" aria-hidden="true">01</span>
                <div class="tl-step__body">
                    <h3>Invite</h3>
                    <p>Create the patient&rsquo;s record and invite them personally, over WhatsApp.</p>
                </div>
            </article>
            <article class="tl-step" data-reveal>
                <span class="tl-step__num" aria-hidden="true">02</span>
                <div class="tl-step__body">
                    <h3>Organize</h3>
                    <p>Appointments, cases, and sessions stay together in one clinical record.</p>
                </div>
            </article>
            <article class="tl-step" data-reveal>
                <span class="tl-step__num" aria-hidden="true">03</span>
                <div class="tl-step__body">
                    <h3>Progress</h3>
                    <p>Track progress and prepare reports from work already recorded.</p>
                </div>
            </article>
        </div>
    </section>

    {{-- ========================================================
         PRIVACY SPLIT
         ======================================================== --}}
    <section class="tl-section tl-section--trust" id="privacy-and-trust">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">Privacy and trust</p>
            <h2>Each side sees exactly what serves their care.</h2>
        </div>

        <div class="tl-split">
            <div class="tl-split__col tl-split__col--patients" data-reveal>
                <h3 class="tl-split__label">For patients</h3>
                <p>A private portal with the reports and progress prepared for them. Nothing more, by design.</p>
            </div>
            <div class="tl-split__col tl-split__col--therapists" data-reveal>
                <h3 class="tl-split__label">For therapists</h3>
                <p>The complete working record &mdash; every appointment, case, session, and report in one place.</p>
            </div>
        </div>
    </section>

    {{-- ========================================================
         PLANS — rendered by the plans partial; id="plans" lives there
         ======================================================== --}}
    @include('partials.public-subscription-plans', ['plansPreview' => $plansPreview ?? ['periods' => [], 'plans' => []]])

    {{-- ========================================================
         FINAL CTA
         ======================================================== --}}
    <section class="tl-section tl-section--cta">
        <div class="tl-cta tl-reveal">
            <div class="tl-cta__copy">
                <p class="tl-kicker">By invitation</p>
                <h2>TheraLink is joined by invitation.</h2>
                <p>We onboard a small number of practices at a time and set each workspace up personally. Tell us about yours.</p>
            </div>
            <div class="tl-cta__actions">
                <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary">
                    <span>Request access</span>
                    <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                </a>
                <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary">Sign in</a>
            </div>
        </div>
        <p class="tl-cta__trust tl-reveal">Encrypted records &middot; Hosted in Frankfurt &middot; Built for Lebanese practices</p>
    </section>

</main>

@include('partials.public-footer')

{{-- Single vanilla-JS file: billing-period toggle + IntersectionObserver scroll reveal --}}
<script defer src="{{ asset('js/public-home.js') }}"></script>

</body>
</html>
