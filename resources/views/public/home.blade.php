<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A1F2E">
    <title>Physiotherapy Practice Management Software | TheraLink</title>
    <meta
        name="description"
        content="Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace."
    >

    {{-- Canonical + Open Graph --}}
    <link rel="canonical" href="{{ url('/home') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Physiotherapy Practice Management Software | TheraLink">
    <meta property="og:description" content="Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace.">
    <meta property="og:url" content="{{ url('/home') }}">

    {{-- Favicon --}}
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    {{-- Font preloads — critical above-the-fold WOFF2 files.
         Fraunces: used for the hero H1 and section headings (display).
         Inter:    used for body/nav/buttons (already loads in inter/index.css but
                   preloading the latin variable file shaves ~80 ms off LCP). --}}
    <link rel="preload" href="{{ asset('fonts/fraunces/fraunces-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/filament/filament/inter/inter-latin-wght-normal-NRMW37G5.woff2') }}"
          as="font" type="font/woff2" crossorigin>

    {{-- Fonts --}}
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">

    {{-- Shared nav / footer / .tl-btn tokens from home.css --}}
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">

    {{-- Homepage-specific: hero, sections, plan cards --}}
    <link rel="stylesheet" href="{{ asset('css/public-home.css') }}">

    {{-- Structured data — SoftwareApplication (TheraLink is practice-management
         software, not a healthcare provider; per the Policies page's own wording). --}}
    <script type="application/ld+json" nonce="{{ $cspNonce }}">
    {
        "@@context": "https://schema.org",
        "@@type": "SoftwareApplication",
        "name": "TheraLink",
        "url": "{{ url('/home') }}",
        "description": "Physiotherapy practice management software that organises patient records, appointments, sessions, and progress in one connected workspace.",
        "applicationCategory": "MedicalApplication",
        "operatingSystem": "Web",
        "inLanguage": "en"
    }
    </script>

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
<body class="tl-home-page">

@include('partials.public-nav')

{{-- ============================================================
     HERO — "The Handoff": diagonal blue→green gradient, floating
     care cards connected by an animated thread
     ============================================================ --}}
<section class="tl-ph-hero" aria-labelledby="tl-ph-hero-heading">
    <div class="tl-ph-hero__inner">

        {{-- Copy column --}}
        <div class="tl-ph-hero__copy">
            <p class="tl-ph-hero__eyebrow" data-hero-animate>Connecting <span class="tl-ph-hero__highlight">therapists</span> and <span class="tl-ph-hero__highlight">patients</span> through organized care.</p>

            <h1 id="tl-ph-hero-heading" class="tl-ph-hero__heading" data-hero-animate>
                The organized way to run your practice.
            </h1>

            <p class="tl-ph-hero__support" data-hero-animate>
                TheraLink keeps patient records, treatment plans, appointments, and
                progress in one place. Patients stay connected to their own care, and therapists spend
                less time on admin and more on treatment.
            </p>

            <div class="tl-ph-hero__actions" data-hero-animate>
                <a href="{{ url('/contact') }}" class="tl-btn tl-ph-hero__cta tl-ph-hero__cta--primary">
                    Request access
                    <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                </a>
                <a href="{{ url('/login') }}" class="tl-btn tl-ph-hero__cta tl-ph-hero__cta--ghost">
                    Sign in
                </a>
            </div>
        </div>

        {{-- Handoff scene — decorative demo cards linked by animated thread --}}
        <div class="tl-ph-hero__scene" aria-hidden="true">
            <div class="tl-ph-handoff">
                {{-- Two filled accent dots only — kept close to the thread path --}}
                <span class="tl-ph-handoff__ambient tl-ph-handoff__ambient--dot-a"></span>
                <span class="tl-ph-handoff__ambient tl-ph-handoff__ambient--dot-b"></span>

                {{-- Path uses the same 0–100 % coordinate space as the card CSS
                     positions (preserveAspectRatio=none), so endpoints stay glued
                     to the card edges across viewport sizes. --}}
                <svg
                    class="tl-ph-handoff__thread"
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    focusable="false"
                    aria-hidden="true"
                >
                    <defs>
                        <linearGradient id="tl-handoff-grad" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#207FBF"/>
                            <stop offset="100%" stop-color="#4CAF93"/>
                        </linearGradient>
                    </defs>
                    {{-- Start: bottom-left of SESSION NOTE · End: top-left of WHATSAPP
                         (coords share the card % layout space; see public-home.css) --}}
                    <path
                        id="tl-handoff-path"
                        class="tl-ph-handoff__path"
                        d="M 44 48 C 28 52, 18 58, 14 62"
                    />
                    <circle class="tl-ph-handoff__endpoint tl-ph-handoff__endpoint--start" cx="44" cy="48" r="1.35" fill="#207FBF"/>
                    <circle class="tl-ph-handoff__endpoint tl-ph-handoff__endpoint--end" cx="14" cy="62" r="1.35" fill="#4CAF93"/>
                    <circle class="tl-ph-handoff__pulse" r="1.5" fill="#5FD3AE">
                        <animateMotion
                            dur="3.6s"
                            repeatCount="indefinite"
                            calcMode="linear"
                        >
                            <mpath href="#tl-handoff-path" xlink:href="#tl-handoff-path"/>
                        </animateMotion>
                    </circle>
                </svg>

                <article class="tl-ph-handoff__card tl-ph-handoff__card--therapist">
                    <p class="tl-ph-handoff__card-label">Session note</p>
                    <p class="tl-ph-handoff__card-title">Mobility improving — week 3</p>
                    <p class="tl-ph-handoff__card-meta">Demo patient &middot; L. Khoury</p>
                    <p class="tl-ph-handoff__card-body">
                        Range of motion up 18%. Continue home exercises before next visit.
                    </p>
                </article>

                <article class="tl-ph-handoff__card tl-ph-handoff__card--patient">
                    <p class="tl-ph-handoff__card-label">WhatsApp reminder</p>
                    <p class="tl-ph-handoff__card-title">Appointment tomorrow</p>
                    <p class="tl-ph-handoff__card-meta">Demo patient &middot; 10:30 AM</p>
                    <p class="tl-ph-handoff__card-body">
                        Your follow-up with Dr. Nassar is confirmed. Reply if you need to reschedule.
                    </p>
                </article>
            </div>
        </div>

    </div>
</section>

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
         HOW IT WORKS
         ======================================================== --}}
    <div class="tl-thread-divider" aria-hidden="true">
        <span class="tl-thread-divider__dot"></span>
        <span class="tl-thread-divider__line"></span>
    </div>

    <section class="tl-section tl-section--workflow" id="how-it-works">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">How it works</p>
            <h2>One workspace for the whole course of care.</h2>
        </div>

        <div class="tl-steps">
            <article class="tl-step" data-reveal>
                <span class="tl-step__icon" aria-hidden="true">
                    <x-heroicon-o-user-plus class="tl-home-icon" width="20" height="20" />
                </span>
                <div class="tl-step__body">
                    <h3>Invite</h3>
                    <p>Create the patient&rsquo;s record and invite them personally, over WhatsApp.</p>
                </div>
            </article>
            <article class="tl-step" data-reveal>
                <span class="tl-step__icon tl-step__icon--green" aria-hidden="true">
                    <x-heroicon-o-calendar-days class="tl-home-icon" width="20" height="20" />
                </span>
                <div class="tl-step__body">
                    <h3>Organize</h3>
                    <p>Appointments, cases, and sessions stay together in one clinical record.</p>
                </div>
            </article>
            <article class="tl-step" data-reveal>
                <span class="tl-step__icon" aria-hidden="true">
                    <x-heroicon-o-arrow-trending-up class="tl-home-icon" width="20" height="20" />
                </span>
                <div class="tl-step__body">
                    <h3>Progress</h3>
                    <p>Track progress and prepare reports from work already recorded.</p>
                </div>
            </article>
        </div>
    </section>

    {{-- ========================================================
         TESTIMONIALS — infinite auto carousel (no names)
         ======================================================== --}}
    <div class="tl-thread-divider" aria-hidden="true">
        <span class="tl-thread-divider__dot"></span>
        <span class="tl-thread-divider__line"></span>
    </div>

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
    <div class="tl-thread-divider" aria-hidden="true">
        <span class="tl-thread-divider__dot"></span>
        <span class="tl-thread-divider__line"></span>
    </div>

    @include('partials.public-subscription-plans', ['plansPreview' => $plansPreview ?? ['periods' => [], 'plans' => []]])

    {{-- ========================================================
         FINAL CTA
         ======================================================== --}}
    <div class="tl-thread-divider" aria-hidden="true">
        <span class="tl-thread-divider__dot"></span>
        <span class="tl-thread-divider__line"></span>
    </div>

    <section class="tl-section tl-section--cta" aria-labelledby="tl-cta-heading">
        <div class="tl-cta tl-reveal">
            <div class="tl-cta__inner">
                <p class="tl-kicker">By invitation</p>
                <h2 id="tl-cta-heading">Set up your practice workspace.</h2>
                <p class="tl-cta__lead">
                    We onboard a small number of practices at a time and configure each workspace personally.
                    Tell us about yours — we&rsquo;ll take it from there.
                </p>
                <div class="tl-cta__actions">
                    <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary">
                        <span>Request access</span>
                        <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary">Sign in</a>
                </div>
                <p class="tl-cta__trust">Encrypted records &middot; Built for therapists worldwide</p>
            </div>
        </div>
    </section>

</main>

@include('partials.public-footer')

{{-- Single vanilla-JS file: billing-period toggle + IntersectionObserver scroll reveal --}}
<script defer src="{{ asset('js/public-home.js') }}"></script>

</body>
</html>
