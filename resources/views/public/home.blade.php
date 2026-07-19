<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#EBF5EE">
    <title>TheraLink | Where care finds connection</title>
    <meta
        name="description"
        content="TheraLink connects therapists and patients through one calm, trusted workspace for communication, continuity, and care."
    >
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home-content-theme.css') }}">
</head>
<body>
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

        <div class="tl-hero__content">
            <div class="tl-hero__copy">
                <article
                    id="tl-copy-card"
                    class="tl-copy-card"
                    aria-live="polite"
                    aria-atomic="true"
                    data-position="lead"
                >
                    <p class="tl-kicker" id="tl-hero-kicker">For physiotherapy practices</p>
                    <h1 id="tl-hero-heading">Run your practice. Keep care connected.</h1>
                    <p class="tl-copy-card__support" id="tl-hero-support">
                        TheraLink brings appointments, patient records, sessions, reports, and progress into one calm workspace.
                    </p>
                    <p class="tl-copy-card__body" id="tl-hero-body">
                        Keep every patient connection clear from first contact through ongoing care.
                    </p>
                    <div class="tl-copy-card__actions">
                        <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary" id="tl-copy-primary">Request access</a>
                        <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary tl-hidden" id="tl-copy-secondary">Sign in</a>
                    </div>
                </article>

            </div>

            <div class="tl-hero__hud">
                <button type="button" class="tl-hero__skip" data-skip-intro>Skip intro</button>

                <div class="tl-progress" aria-label="Hero chapter progress">
                    <div class="tl-progress__rail" aria-hidden="true">
                        <span class="tl-progress__fill" id="tl-progress-fill"></span>
                    </div>
                    <p class="tl-progress__current" id="tl-progress-current">Enter</p>
                    <div class="tl-phase-nav" role="group" aria-label="Hero chapters">
                        <button type="button" class="tl-phase-nav__button is-active" data-phase-dot="enter">Enter</button>
                        <button type="button" class="tl-phase-nav__button tl-phase-nav__button--frame" data-phase-dot="frame1">Policies</button>
                        <button type="button" class="tl-phase-nav__button tl-phase-nav__button--frame" data-phase-dot="frame2">About</button>
                        <button type="button" class="tl-phase-nav__button tl-phase-nav__button--frame" data-phase-dot="frame3">Contact</button>
                        <button type="button" class="tl-phase-nav__button" data-phase-dot="reveal">TheraLink</button>
                    </div>
                </div>

                <p class="tl-webgl-note" role="status">
                    Reduced motion is enabled or WebGL is unavailable. Showing a stable therapist workspace instead.
                </p>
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
        <section class="tl-section tl-section--intro" id="features">
            <div class="tl-section__heading">
                <p class="tl-kicker">Features</p>
                <svg class="tl-link-mark tl-link-mark--heading" viewBox="0 0 112 56" aria-hidden="true" focusable="false">
                    <rect class="tl-link-mark__loop tl-link-mark__loop--blue" x="8" y="13" width="58" height="30" rx="15" transform="rotate(-8 37 28)" />
                    <rect class="tl-link-mark__loop tl-link-mark__loop--green" x="46" y="13" width="58" height="30" rx="15" transform="rotate(8 75 28)" />
                </svg>
                <h2>The platform is built around a calm care relationship.</h2>
                <p>
                    TheraLink keeps communication, scheduling, progress, and support inside one coherent system so patients and therapists do not have to reconstruct the story of care across scattered tools.
                </p>
            </div>

            <div class="tl-feature-grid">
                <div class="tl-card-connector" aria-hidden="true">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
                <article class="tl-card">
                    <svg class="tl-link-mark tl-link-mark--card" viewBox="0 0 112 56" aria-hidden="true" focusable="false">
                        <rect class="tl-link-mark__loop tl-link-mark__loop--blue" x="8" y="13" width="58" height="30" rx="15" transform="rotate(-8 37 28)" />
                        <rect class="tl-link-mark__loop tl-link-mark__loop--green" x="46" y="13" width="58" height="30" rx="15" transform="rotate(8 75 28)" />
                    </svg>
                    <h3>Connect</h3>
                    <p>Reach the right person through one trusted channel designed for continuity instead of fragmentation.</p>
                </article>
                <article class="tl-card">
                    <span class="tl-feature-node tl-feature-node--organize" aria-hidden="true"></span>
                    <h3>Organize</h3>
                    <p>Sessions, messages, and care details stay together in a workspace that remains readable under real clinical pressure.</p>
                </article>
                <article class="tl-card">
                    <span class="tl-feature-node tl-feature-node--support" aria-hidden="true"></span>
                    <h3>Support</h3>
                    <p>Progress stays visible for both sides so the care journey keeps moving forward with more clarity and less friction.</p>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--workflow" id="how-it-works">
            <div class="tl-section__heading">
                <p class="tl-kicker">How it works</p>
                <svg class="tl-link-mark tl-link-mark--heading" viewBox="0 0 112 56" aria-hidden="true" focusable="false">
                    <rect class="tl-link-mark__loop tl-link-mark__loop--blue" x="8" y="13" width="58" height="30" rx="15" transform="rotate(-8 37 28)" />
                    <rect class="tl-link-mark__loop tl-link-mark__loop--green" x="46" y="13" width="58" height="30" rx="15" transform="rotate(8 75 28)" />
                </svg>
                <h2>One workspace, from first message to ongoing care.</h2>
            </div>

            <div class="tl-steps">
                <div class="tl-care-path" aria-hidden="true">
                    <span class="tl-care-path__pulse"></span>
                </div>
                <article class="tl-step">
                    <span>01</span>
                    <h3>Invite and connect</h3>
                    <p>Bring patients into a private digital space that feels consistent with the care experience in the room.</p>
                </article>
                <article class="tl-step">
                    <span>02</span>
                    <h3>Run the practice clearly</h3>
                    <p>Sessions, notes, messages, and progress details stay in one dependable workspace instead of separate threads.</p>
                </article>
                <article class="tl-step">
                    <span>03</span>
                    <h3>Keep support moving</h3>
                    <p>Patients know where to look, therapists know what matters, and the relationship keeps its momentum between visits.</p>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--split">
            <div class="tl-split">
                <article class="tl-panel">
                    <p class="tl-kicker">Patient benefits</p>
                    <h2>A space that feels safe to enter.</h2>
                    <ul class="tl-list">
                        <li>Clear access to plans, reports, and shared updates.</li>
                        <li>One calmer experience instead of scattered files and disconnected messages.</li>
                        <li>Confidence that care stays personal, private, and continuous.</li>
                    </ul>
                </article>

                <div class="tl-benefit-link" aria-hidden="true">
                    <svg class="tl-link-mark tl-link-mark--benefits" viewBox="0 0 112 56" focusable="false">
                        <rect class="tl-link-mark__loop tl-link-mark__loop--blue" x="8" y="13" width="58" height="30" rx="15" transform="rotate(-8 37 28)" />
                        <rect class="tl-link-mark__loop tl-link-mark__loop--green" x="46" y="13" width="58" height="30" rx="15" transform="rotate(8 75 28)" />
                    </svg>
                </div>

                <article class="tl-panel">
                    <p class="tl-kicker">Therapist benefits</p>
                    <h2>A practice environment that supports real care.</h2>
                    <ul class="tl-list">
                        <li>Appointments, sessions, notes, and follow-up in one reliable workflow.</li>
                        <li>Better continuity across communication, recovery, and records.</li>
                        <li>A premium patient experience that reflects the professionalism of the practice.</li>
                    </ul>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--privacy">
            <div class="tl-privacy">
                <div>
                    <p class="tl-kicker">Privacy and trust</p>
                    <svg class="tl-link-mark tl-link-mark--trust" viewBox="0 0 112 56" aria-hidden="true" focusable="false">
                        <rect class="tl-link-mark__loop tl-link-mark__loop--blue" x="8" y="13" width="58" height="30" rx="15" transform="rotate(-8 37 28)" />
                        <rect class="tl-link-mark__loop tl-link-mark__loop--green" x="46" y="13" width="58" height="30" rx="15" transform="rotate(8 75 28)" />
                    </svg>
                    <h2>The connection matters most when it is trusted.</h2>
                </div>
                <div class="tl-privacy__cards">
                    <article class="tl-stat">
                        <strong>Private sharing</strong>
                        <p>Patients see what is intended for them, while therapists keep sensitive information organized without oversharing.</p>
                    </article>
                    <article class="tl-stat">
                        <strong>Consistent care</strong>
                        <p>Messages, schedules, and progress stay connected across each stage of treatment instead of drifting apart.</p>
                    </article>
                    <article class="tl-stat">
                        <strong>Readable workflow</strong>
                        <p>The interface stays composed and human, so the technology supports care instead of dominating it.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="tl-section" id="pricing">
            <div class="tl-section__heading">
                <p class="tl-kicker">Pricing</p>
                <h2>Flexible plans for practices that value continuity.</h2>
                <p>TheraLink can scale from solo care to coordinated teams without giving up the calm experience patients depend on.</p>
            </div>

            <div class="tl-pricing-grid">
                <article class="tl-card tl-card--pricing">
                    <p class="tl-plan-label">Starter</p>
                    <p class="tl-price">Flexible</p>
                    <p>For therapists shaping a more connected patient experience.</p>
                    <a href="{{ url('/about') }}" class="tl-btn tl-btn--secondary">Learn more</a>
                </article>

                <article class="tl-card tl-card--pricing tl-card--featured">
                    <p class="tl-plan-label">Professional</p>
                    <p class="tl-price">Custom</p>
                    <p>For growing practices that need stronger patient continuity, privacy, and coordination.</p>
                    <a href="#features" class="tl-btn tl-btn--primary">Explore features</a>
                </article>

                <article class="tl-card tl-card--pricing">
                    <p class="tl-plan-label">Clinic</p>
                    <p class="tl-price">Tailored</p>
                    <p>For multi-clinician teams that need shared visibility without losing the human feel of care.</p>
                    <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary">Sign in</a>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--about" id="about">
            <div class="tl-about">
                <div class="tl-about__copy">
                    <p class="tl-kicker">About TheraLink</p>
                    <h2>Thera for care. Link for the relationship that carries it forward.</h2>
                    <p>
                        TheraLink exists to make the bond between patient and therapist clearer, calmer, and easier to sustain. It is not an abstract tech demo or a cold admin wall. It is a trusted room for ongoing care.
                    </p>
                </div>

                <div class="tl-about__accent" aria-hidden="true">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </div>
        </section>

        <section class="tl-section tl-section--cta">
            <div class="tl-cta">
                <div class="tl-cta__mark" aria-hidden="true">
                    <svg class="tl-link-mark tl-link-mark--cta" viewBox="0 0 112 56" focusable="false">
                        <rect class="tl-link-mark__loop tl-link-mark__loop--blue" x="8" y="13" width="58" height="30" rx="15" transform="rotate(-8 37 28)" />
                        <rect class="tl-link-mark__loop tl-link-mark__loop--green" x="46" y="13" width="58" height="30" rx="15" transform="rotate(8 75 28)" />
                    </svg>
                </div>
                <div>
                    <p class="tl-kicker">Final CTA</p>
                    <h2>Bring therapists and patients into one connected space.</h2>
                    <p>Explore the product or sign in to continue with the TheraLink workspace.</p>
                </div>
                <div class="tl-cta__actions">
                    <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary">Request access</a>
                    <a href="{{ url('/login') }}" class="tl-btn tl-btn--secondary">Sign in</a>
                </div>
            </div>
        </section>
    </main>

    @include('partials.public-footer')

    <script src="{{ asset('js/vendor/three/0.158.0/three.min.js') }}"></script>
    {{-- Import map so the ESM post-processing addons resolve "three" to the single UMD instance above. --}}
    <script type="importmap" nonce="{{ $cspNonce }}">
    {
        "imports": {
            "three": "{{ asset('js/vendor/three/0.158.0/three-shim.js') }}"
        }
    }
    </script>
    {{-- Desktop/high-tier post-processing passes (EffectComposer, SAO, selective bloom); loaded after first paint. --}}
    <script type="module" nonce="{{ $cspNonce }}" src="{{ asset('js/filament/public/home-workspace-post.js') }}"></script>
    <script src="{{ asset('js/vendor/gsap/3.12.5/gsap.min.js') }}"></script>
    <script src="{{ asset('js/vendor/gsap/3.12.5/ScrollTrigger.min.js') }}"></script>
    <script src="{{ asset('js/filament/public/home-workspace-config.js') }}"></script>
    <script src="{{ asset('js/filament/public/home-workspace-scene.js') }}"></script>
    <script src="{{ asset('js/filament/public/home-workspace.js') }}"></script>
</body>
</html>
