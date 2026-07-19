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
                <button type="button" class="tl-hero__skip" data-skip-intro>Skip intro</button>

                <div class="tl-progress" aria-label="Hero chapter progress">
                    <div class="tl-progress__rail" aria-hidden="true">
                        <span class="tl-progress__fill" id="tl-progress-fill"></span>
                    </div>
                    <p class="tl-progress__current" id="tl-progress-current">Enter</p>
                    <div class="tl-phase-nav" role="group" aria-label="Hero chapters">
                        <button type="button" class="tl-phase-nav__button is-active" data-phase-dot="enter" aria-pressed="true">Enter</button>
                        <button type="button" class="tl-phase-nav__button tl-phase-nav__button--frame" data-phase-dot="frame1" aria-pressed="false">Policies</button>
                        <button type="button" class="tl-phase-nav__button tl-phase-nav__button--frame" data-phase-dot="frame2" aria-pressed="false">About</button>
                        <button type="button" class="tl-phase-nav__button tl-phase-nav__button--frame" data-phase-dot="frame3" aria-pressed="false">Contact</button>
                        <button type="button" class="tl-phase-nav__button" data-phase-dot="reveal" aria-pressed="false">TheraLink</button>
                    </div>
                </div>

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
            <symbol id="tl-icon-link" viewBox="0 0 24 24">
                <path d="M9.5 14.5 14.5 9.5" />
                <path d="m7.2 16.8-1.4 1.4a3.5 3.5 0 0 1-5-5l3-3a3.5 3.5 0 0 1 5 0" />
                <path d="m16.8 7.2 1.4-1.4a3.5 3.5 0 1 1 5 5l-3 3a3.5 3.5 0 0 1-5 0" transform="translate(-.8 -.8)" />
            </symbol>
            <symbol id="tl-icon-folder-check" viewBox="0 0 24 24">
                <path d="M3 6.5h6l2 2h10v10.5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z" />
                <path d="m9 15 2 2 4-4" />
            </symbol>
            <symbol id="tl-icon-heart-hand" viewBox="0 0 24 24">
                <path d="M12 10.6c-2.8-3.5-7-1.5-7 1.8 0 2.5 3 4.7 7 7.1 4-2.4 7-4.6 7-7.1 0-3.3-4.2-5.3-7-1.8Z" />
                <path d="M2 7.5h3.2c1 0 1.8.8 1.8 1.8v8.2H4.5A2.5 2.5 0 0 1 2 15Z" />
            </symbol>
            <symbol id="tl-icon-user-plus" viewBox="0 0 24 24">
                <circle cx="9" cy="8" r="3.5" />
                <path d="M3 20v-2a5 5 0 0 1 5-5h2a5 5 0 0 1 4.7 3.3" />
                <path d="M18 10v7M14.5 13.5h7" />
            </symbol>
            <symbol id="tl-icon-calendar-check" viewBox="0 0 24 24">
                <rect x="3" y="5" width="18" height="16" rx="2" />
                <path d="M7 3v4M17 3v4M3 10h18m-12 5 2 2 4-4" />
            </symbol>
            <symbol id="tl-icon-progress" viewBox="0 0 24 24">
                <path d="M4 20V10M10 20V5M16 20v-7M22 20V3" />
                <path d="m3 14 6-5 6 2 6-6" />
            </symbol>
            <symbol id="tl-icon-user-heart" viewBox="0 0 24 24">
                <circle cx="8" cy="7" r="3.5" />
                <path d="M2.5 20v-2.2a5.5 5.5 0 0 1 9.8-3.4" />
                <path d="M17.5 20.5c-3.5-2.1-5-3.4-5-5.4 0-2.6 3.3-3.4 5-1.3 1.7-2.1 5-1.3 5 1.3 0 2-1.5 3.3-5 5.4Z" />
            </symbol>
            <symbol id="tl-icon-stethoscope" viewBox="0 0 24 24">
                <path d="M5 3v5a5 5 0 0 0 10 0V3M3 3h4M13 3h4" />
                <path d="M10 13v2a5 5 0 0 0 10 0v-1" />
                <circle cx="20" cy="11" r="2" />
            </symbol>
            <symbol id="tl-icon-shield-lock" viewBox="0 0 24 24">
                <path d="M12 2 4 5v6c0 5.2 3.4 9.3 8 11 4.6-1.7 8-5.8 8-11V5Z" />
                <rect x="8.5" y="10.5" width="7" height="5.5" rx="1" />
                <path d="M10 10.5V9a2 2 0 0 1 4 0v1.5" />
            </symbol>
            <symbol id="tl-icon-eye" viewBox="0 0 24 24">
                <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z" />
                <circle cx="12" cy="12" r="2.5" />
            </symbol>
            <symbol id="tl-icon-clipboard" viewBox="0 0 24 24">
                <rect x="5" y="4" width="14" height="18" rx="2" />
                <path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h4" />
            </symbol>
            <symbol id="tl-icon-user" viewBox="0 0 24 24">
                <circle cx="12" cy="7" r="4" />
                <path d="M4 22v-2a7 7 0 0 1 7-7h2a7 7 0 0 1 7 7v2" />
            </symbol>
            <symbol id="tl-icon-building" viewBox="0 0 24 24">
                <path d="M4 22V4h11v18M15 9h5v13M8 8h3M8 12h3M8 16h3M18 13h.01M18 17h.01M2 22h20" />
            </symbol>
            <symbol id="tl-icon-users" viewBox="0 0 24 24">
                <circle cx="9" cy="8" r="3.5" />
                <path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v2" />
                <path d="M16 5.5a3 3 0 0 1 0 5.5M18 13a5 5 0 0 1 4 5v2" />
            </symbol>
            <symbol id="tl-icon-info" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9" />
                <path d="M12 11v6M12 7.5h.01" />
            </symbol>
            <symbol id="tl-icon-check" viewBox="0 0 24 24">
                <path d="m5 13 4 4 10-10" />
            </symbol>
            <symbol id="tl-icon-tag" viewBox="0 0 24 24">
                <path d="M10.5 3h3.9a2 2 0 0 1 1.4.6l5.6 5.6a2 2 0 0 1 0 2.8l-6.9 6.9a2 2 0 0 1-2.8 0L5.5 12.5A2 2 0 0 1 5 11.1V7.2A4.2 4.2 0 0 1 10.5 3Z" />
                <circle cx="9.5" cy="9.5" r="1.2" />
            </symbol>
        </svg>

        <section class="tl-section tl-section--features" id="features">
            <div class="tl-section__heading">
                <p class="tl-kicker">Features</p>
                <svg class="tl-link-mark" viewBox="0 0 84 38" aria-hidden="true" focusable="false">
                    <path class="tl-link-mark__path" d="M13 19h18c7 0 8-10 17-10h23" />
                    <path class="tl-link-mark__path" d="M13 19h18c7 0 8 10 17 10h23" />
                    <circle class="tl-link-mark__node" cx="9" cy="19" r="5" />
                    <circle class="tl-link-mark__node" cx="75" cy="19" r="5" />
                    <circle class="tl-link-mark__center" cx="42" cy="19" r="3" />
                </svg>
                <h2>Essential practice tools, connected around care.</h2>
                <p>
                    TheraLink keeps day-to-day therapy practice work in one clear workspace, with focused access for patients where it supports their care.
                </p>
            </div>

            <div class="tl-availability" role="note" aria-label="Current discipline availability">
                <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-info"></use></svg></span>
                <p>
                    <strong>Physiotherapy first.</strong>
                    TheraLink is launching first for physiotherapy practices. The platform is designed to expand across therapy disciplines as additional modules become available.
                </p>
            </div>

            <div class="tl-feature-grid">
                <article class="tl-card">
                    <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-link"></use></svg></span>
                    <h3>Connect</h3>
                    <p>Activate patient accounts through WhatsApp and give patients limited portal access to the care information prepared for them.</p>
                    <ul class="tl-capability-list" aria-label="Connect capabilities">
                        <li>WhatsApp activation</li>
                        <li>Patient portal</li>
                    </ul>
                </article>
                <article class="tl-card">
                    <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-folder-check"></use></svg></span>
                    <h3>Organize</h3>
                    <p>Keep the operational details of care easy to find, from the next appointment to the complete clinical record.</p>
                    <ul class="tl-capability-list" aria-label="Organize capabilities">
                        <li>Appointments</li>
                        <li>Patient records</li>
                        <li>Cases</li>
                        <li>Sessions</li>
                    </ul>
                </article>
                <article class="tl-card">
                    <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-heart-hand"></use></svg></span>
                    <h3>Support</h3>
                    <p>Record progress over time and prepare reports that help the practice keep each course of care understandable.</p>
                    <ul class="tl-capability-list" aria-label="Support capabilities">
                        <li>Reports</li>
                        <li>Progress tracking</li>
                    </ul>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--workflow" id="how-it-works">
            <div class="tl-section__heading">
                <p class="tl-kicker">How it works</p>
                <h2>A clear path from activation to progress.</h2>
                <p>Each step stays tied to a real part of the TheraLink workflow, without adding another disconnected tool.</p>
            </div>

            <div class="tl-steps">
                <div class="tl-care-path" aria-hidden="true"></div>
                <article class="tl-step">
                    <span class="tl-step__node">01</span>
                    <div class="tl-step__body">
                        <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-user-plus"></use></svg></span>
                        <h3>Invite and connect</h3>
                        <p>Create the patient record, then use WhatsApp account activation to help the patient access their limited portal.</p>
                    </div>
                </article>
                <article class="tl-step">
                    <span class="tl-step__node">02</span>
                    <div class="tl-step__body">
                        <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-calendar-check"></use></svg></span>
                        <h3>Organize the practice</h3>
                        <p>Manage appointments, patient records, cases, and sessions as part of one organized clinical workflow.</p>
                    </div>
                </article>
                <article class="tl-step">
                    <span class="tl-step__node">03</span>
                    <div class="tl-step__body">
                        <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-progress"></use></svg></span>
                        <h3>Keep care moving</h3>
                        <p>Track progress, prepare reports, and make the appropriate information available through the patient portal.</p>
                    </div>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--benefits" id="benefits">
            <div class="tl-section__heading">
                <p class="tl-kicker">Benefits</p>
                <h2>Useful context for patients. A clearer workflow for therapists.</h2>
                <p>Each side sees the part of the care journey that helps them act, while the practice keeps the complete working record together.</p>
            </div>

            <div class="tl-split">
                <article class="tl-panel">
                    <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-user-heart"></use></svg></span>
                    <p class="tl-kicker">For patients</p>
                    <h2>The right care information in one place.</h2>
                    <ul class="tl-list">
                        <li>Limited portal access keeps the patient experience focused.</li>
                        <li>Shared reports and progress information remain easy to revisit.</li>
                        <li>WhatsApp activation makes the account-start process familiar.</li>
                    </ul>
                </article>
                <article class="tl-panel">
                    <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-stethoscope"></use></svg></span>
                    <p class="tl-kicker">For therapists</p>
                    <h2>Clinical work that stays organized.</h2>
                    <ul class="tl-list">
                        <li>Appointments, records, cases, and sessions follow one workflow.</li>
                        <li>Progress tracking keeps changes visible across the course of care.</li>
                        <li>Reports can be prepared from the information already kept in TheraLink.</li>
                    </ul>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--trust" id="privacy-and-trust">
            <div class="tl-privacy">
                <div class="tl-privacy__intro">
                    <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-shield-lock"></use></svg></span>
                    <p class="tl-kicker">Privacy and trust</p>
                    <h2>Clear access boundaries keep the workspace understandable.</h2>
                    <p>The practice keeps the working clinical record, while patients receive limited portal access to the information made available to them.</p>
                </div>
                <div class="tl-privacy__cards">
                    <article class="tl-stat">
                        <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-eye"></use></svg></span>
                        <div>
                            <h3>Intentional patient access</h3>
                            <p>The portal is deliberately limited, helping patients focus on the care information prepared for them.</p>
                        </div>
                    </article>
                    <article class="tl-stat">
                        <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-clipboard"></use></svg></span>
                        <div>
                            <h3>Complete practice context</h3>
                            <p>Patient records, cases, sessions, reports, and progress remain available to the practice workflow.</p>
                        </div>
                    </article>
                    <article class="tl-stat">
                        <span class="tl-icon-wrap" aria-hidden="true"><svg class="tl-icon"><use href="#tl-icon-user-plus"></use></svg></span>
                        <div>
                            <h3>Recognizable account activation</h3>
                            <p>WhatsApp activation gives patients a clear route into their TheraLink account.</p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        @include('partials.public-subscription-plans', ['plansPreview' => $plansPreview ?? ['periods' => [], 'plans' => []]])

        <section class="tl-section tl-section--cta">
            <div class="tl-cta">
                <div class="tl-cta__copy">
                    <svg class="tl-link-mark tl-link-mark--cta" viewBox="0 0 84 38" aria-hidden="true" focusable="false">
                        <path class="tl-link-mark__path" d="M13 19h18c7 0 8-10 17-10h23" />
                        <path class="tl-link-mark__path" d="M13 19h18c7 0 8 10 17 10h23" />
                        <circle class="tl-link-mark__node" cx="9" cy="19" r="5" />
                        <circle class="tl-link-mark__node" cx="75" cy="19" r="5" />
                        <circle class="tl-link-mark__center" cx="42" cy="19" r="3" />
                    </svg>
                    <p class="tl-kicker">Start a conversation</p>
                    <h2>Bring your therapy practice workflow into one clear space.</h2>
                    <p>Ask about TheraLink or sign in to continue with appointments, records, cases, sessions, reports, and progress tracking.</p>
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
    <script src="{{ asset('js/filament/public/home-plans.js') }}"></script>
</body>
</html>
