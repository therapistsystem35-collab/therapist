<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#EBF5EE">
    <title>TheraLink | Connected care for therapy practices</title>
    <meta
        name="description"
        content="TheraLink helps therapy practices organize appointments, patient records, sessions, reports, and progress in one connected workspace. Launching first with physiotherapy."
    >
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home-content-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home-plans.css') }}">
</head>
<body>
    {{-- WebGL handoff loader: dormant until bootstrap injects scene scripts (home-hero-bootstrap.js). --}}
    <div class="tl-home-loader" data-home-loader role="status" aria-label="Loading TheraLink workspace">
        <span class="tl-home-loader__logo-crop" aria-hidden="true">
            <img
                class="tl-home-loader__logo-img tl-home-loader__logo-img--silhouette"
                src="{{ asset('Images/Logo-dashboards.png') }}"
                alt=""
            >
            <img
                class="tl-home-loader__logo-img tl-home-loader__logo-img--color"
                src="{{ asset('Images/Logo-dashboards.png') }}"
                alt=""
            >
        </span>
    </div>

    {{-- No-JS: the loader never dismisses and setStaticMode() never adds body.tl-static,
         so hide the overlay and mirror the static-mode layout. Sibling rules in home.css —
         update together: base hero 420–435 / content 793–797 / copy-card 874–895,
         body.tl-static 1491 & 1816–1831, cinematic track 1677 & 1948–1986. --}}
    <noscript>
        <style nonce="{{ $cspNonce }}">
            [data-home-loader] {
                display: none;
            }

            /* body.tl-static .tl-webgl-note — home.css:1491 */
            body:not(.tl-static) .tl-webgl-note {
                display: block;
            }

            /* Restore base hero values overridden by the tablet cinematic track — home.css:1948–1986 */
            @media (min-width: 768px) and (max-width: 1119px) {
                body:not(.tl-static) .tl-hero {
                    height: auto;
                    min-height: 100vh;
                    min-height: 100svh;
                }

                body:not(.tl-static) .tl-hero__stage {
                    position: absolute;
                    inset: 0;
                    width: auto;
                    height: auto;
                }

                body:not(.tl-static) .tl-hero__content {
                    padding: var(--tl-hero-safe-top) clamp(18px, 3vw, 28px) 26px;
                }

                body:not(.tl-static) .tl-copy-card {
                    max-height: none;
                }
            }

            /* body.tl-static mobile values copied verbatim — home.css:1816–1831 (track: 1677) */
            @media (max-width: 767px) {
                body:not(.tl-static) .tl-webgl-note {
                    bottom: 16px;
                }

                body:not(.tl-static) .tl-hero {
                    min-height: 0;
                    padding-top: calc(var(--tl-nav-height) + env(safe-area-inset-top));
                    overflow: clip;
                }

                body:not(.tl-static) .tl-hero__stage {
                    position: relative;
                    top: auto;
                    height: calc(100svh - var(--tl-nav-height) - env(safe-area-inset-top));
                    min-height: 620px;
                }
            }
        </style>
    </noscript>

    @include('partials.public-nav')

    <section
        id="tl-hero"
        class="tl-hero"
        aria-labelledby="tl-hero-heading"
        aria-describedby="tl-hero-support"
        data-scene="loading"
        data-phase="enter"
        data-card-position="lead"
    >
        <div class="tl-hero__stage" data-cinematic-stage>
            <canvas id="tl-canvas" class="tl-hero__canvas" aria-hidden="true" role="presentation"></canvas>
            <div class="tl-hero__ambient" aria-hidden="true"></div>

            <div class="tl-hero__fallback" aria-hidden="true">
                <div class="tl-fallback-room">
                    <span class="tl-fallback-room__door"></span>
                    <span class="tl-fallback-room__wall"></span>
                    <span class="tl-fallback-room__window"></span>
                    <span class="tl-fallback-room__certificate"></span>
                    <span class="tl-fallback-room__panel tl-fallback-room__panel--one"></span>
                    <span class="tl-fallback-room__panel tl-fallback-room__panel--two"></span>
                    <span class="tl-fallback-room__panel tl-fallback-room__panel--three"></span>
                    <span class="tl-fallback-room__shelf"></span>
                    <span class="tl-fallback-room__floor"></span>
                    <span class="tl-fallback-room__desk"></span>
                    <span class="tl-fallback-room__monitor"></span>
                    <span class="tl-fallback-room__keyboard"></span>
                    <span class="tl-fallback-room__chair tl-fallback-room__chair--patient"></span>
                    <span class="tl-fallback-room__chair tl-fallback-room__chair--therapist"></span>
                    <span class="tl-fallback-room__lamp"></span>
                    <span class="tl-fallback-room__plant"></span>
                    <span class="tl-fallback-room__path"></span>
                </div>
            </div>

            <div class="tl-hero__hud">
                <p class="tl-webgl-note" role="status">
                    Showing a stable therapist workspace for your current browser, motion, or data settings.
                </p>
            </div>

            <div class="tl-hero__content">
                <div class="tl-hero__copy">
                    <article
                        id="tl-copy-card"
                        class="tl-copy-card"
                        aria-live="polite"
                        aria-atomic="true"
                        data-position="lead"
                    >
                        <p class="tl-kicker" id="tl-hero-kicker">For modern therapy practices</p>
                        <h1 id="tl-hero-heading"><span class="tl-copy-card__headline-line">Run your practice.</span><span class="tl-copy-card__headline-line">Keep care connected.</span></h1>
                        <p class="tl-copy-card__support" id="tl-hero-support">
                            TheraLink brings appointments, patient records, sessions, reports, and progress into one calm workspace for therapy practices.
                        </p>
                        <p class="tl-copy-card__body" id="tl-hero-body">
                            Launching first with physiotherapy, with more therapy disciplines to follow.
                        </p>
                        <div class="tl-copy-card__actions">
                            <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary" id="tl-copy-primary">Request access</a>
                            <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary" id="tl-copy-secondary">Sign in</a>
                        </div>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <nav class="tl-cinematic-destinations" aria-label="Cinematic destinations">
        <article class="tl-cinematic-destination">
            <p class="tl-cinematic-destination__kicker">Trust &amp; privacy</p>
            <h2>Policies</h2>
            <p>Clear privacy, terms, and trust guidance for every person using TheraLink.</p>
            <a href="{{ url('/policies') }}">Read policies</a>
        </article>
        <article class="tl-cinematic-destination">
            <p class="tl-cinematic-destination__kicker">Our purpose</p>
            <h2>About Us</h2>
            <p>Meet the purpose and principles behind a calmer, more connected care workspace.</p>
            <a href="{{ url('/about') }}">Discover our story</a>
        </article>
        <article class="tl-cinematic-destination">
            <p class="tl-cinematic-destination__kicker">Let&rsquo;s talk</p>
            <h2>Contact</h2>
            <p>Questions about TheraLink? Reach our team and start a clear conversation.</p>
            <a href="{{ url('/contact') }}">Contact our team</a>
        </article>
    </nav>

    <main id="main-content" class="tl-main tl-content-theme">
        <svg class="tl-icon-sprite" aria-hidden="true" focusable="false">
            <symbol id="tl-icon-check" viewBox="0 0 24 24">
                <path d="m5 13 4 4 10-10" />
            </symbol>
            <symbol id="tl-icon-tag" viewBox="0 0 24 24">
                <path d="M10.5 3h3.9a2 2 0 0 1 1.4.6l5.6 5.6a2 2 0 0 1 0 2.8l-6.9 6.9a2 2 0 0 1-2.8 0L5.5 12.5A2 2 0 0 1 5 11.1V7.2A4.2 4.2 0 0 1 10.5 3Z" />
                <circle cx="9.5" cy="9.5" r="1.2" />
            </symbol>
        </svg>

        <section class="tl-section tl-section--workflow" id="how-it-works">
            <div class="tl-section__heading tl-reveal">
                <p class="tl-kicker">How it works</p>
                <h2>One workspace for the whole course of care.</h2>
            </div>

            <div class="tl-steps">
                <article class="tl-step tl-reveal">
                    <span class="tl-step__num" aria-hidden="true">01</span>
                    <div class="tl-step__body">
                        <h3>Invite</h3>
                        <p>Create the patient&rsquo;s record and invite them personally, over WhatsApp.</p>
                    </div>
                </article>
                <article class="tl-step tl-reveal">
                    <span class="tl-step__num" aria-hidden="true">02</span>
                    <div class="tl-step__body">
                        <h3>Organize</h3>
                        <p>Appointments, cases, and sessions stay together in one clinical record.</p>
                    </div>
                </article>
                <article class="tl-step tl-reveal">
                    <span class="tl-step__num" aria-hidden="true">03</span>
                    <div class="tl-step__body">
                        <h3>Progress</h3>
                        <p>Track progress and prepare reports from work already recorded.</p>
                    </div>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--trust" id="privacy-and-trust">
            <div class="tl-section__heading tl-reveal">
                <p class="tl-kicker">Privacy and trust</p>
                <h2>Each side sees exactly what serves their care.</h2>
            </div>

            <div class="tl-split tl-reveal">
                <div class="tl-split__col">
                    <h3 class="tl-split__label">For patients</h3>
                    <p>A private portal with the reports and progress prepared for them. Nothing more, by design.</p>
                </div>
                <div class="tl-split__col">
                    <h3 class="tl-split__label">For therapists</h3>
                    <p>The complete working record &mdash; every appointment, case, session, and report in one place.</p>
                </div>
            </div>
        </section>

        @include('partials.public-subscription-plans', ['plansPreview' => $plansPreview ?? ['periods' => [], 'plans' => []]])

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

    {{-- Hero scene/vendor scripts are injected after first paint by home-hero-bootstrap.js (ordered chain). --}}
    <script nonce="{{ $cspNonce }}">
        window.__theralinkHome = {
            nonce: @js($cspNonce),
            urls: {
                three: @js(asset('js/vendor/three/0.158.0/three.min.js')),
                threeShim: @js(asset('js/vendor/three/0.158.0/three-shim.js')),
                gsap: @js(asset('js/vendor/gsap/3.12.5/gsap.min.js')),
                scrollTrigger: @js(asset('js/vendor/gsap/3.12.5/ScrollTrigger.min.js')),
                config: @js(asset('js/filament/public/home-workspace-config.js')),
                scene: @js(asset('js/filament/public/home-workspace-scene.js')),
                workspace: @js(asset('js/filament/public/home-workspace.js')),
                post: @js(asset('js/filament/public/home-workspace-post.js')),
                reveal: @js(asset('js/filament/public/home-reveal.js'))
            }
        };
    </script>
    <script defer src="{{ asset('js/filament/public/home-loader.js') }}"></script>
    <script defer nonce="{{ $cspNonce }}" src="{{ asset('js/filament/public/home-hero-bootstrap.js') }}"></script>
    <script defer src="{{ asset('js/filament/public/home-plans.js') }}"></script>
    <script defer src="{{ asset('js/filament/public/home-interactions.js') }}"></script>
</body>
</html>
