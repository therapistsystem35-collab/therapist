<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A1F2E">
    <title>About TheraLink | Physiotherapy Practice Management Software</title>
    <meta
        name="description"
        content="Learn why TheraLink was built to help physiotherapy clinics in Lebanon organise patient records, appointments, sessions, and progress in one connected workspace."
    >
    <meta property="og:type" content="website">
    <meta property="og:title" content="About TheraLink | Physiotherapy Practice Management Software">
    <meta
        property="og:description"
        content="Learn why TheraLink was built to help physiotherapy clinics in Lebanon organise patient records, appointments, sessions, and progress in one connected workspace."
    >
    <meta property="og:url" content="{{ url('/about') }}">
    <link rel="canonical" href="{{ url('/about') }}">
    <link rel="preload" href="{{ asset('fonts/fraunces/fraunces-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/filament/filament/inter/inter-latin-wght-normal-NRMW37G5.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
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
                    <p class="tl-about-eyebrow">About TheraLink</p>
                    <h1 id="about-hero-heading">Care works better when everything stays connected.</h1>
                    <p class="tl-about-hero__lead">
                        TheraLink brings the essential parts of a therapy practice into one clear workspace—helping care professionals organize appointments, patient records, sessions, reports, and progress without losing sight of the person receiving care.
                    </p>
                    <p class="tl-about-availability">
                        <span class="tl-about-availability__dot" aria-hidden="true"></span>
                        Launching first with physiotherapy, with additional therapy disciplines to follow as dedicated modules become available.
                    </p>
                    <div class="tl-about-actions">
                        <a href="{{ url('/home') }}#how-it-works" class="tl-btn tl-btn--primary">Explore the platform</a>
                        <a href="{{ url('/contact') }}" class="tl-btn tl-btn--secondary">Contact Us</a>
                    </div>
                </div>

                <div
                    class="tl-connection-map"
                    role="img"
                    aria-label="TheraLink connects the patient and therapist with appointments, records, sessions, and reports."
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
                        <span>Patient</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--person tl-connection-map__node--therapist" aria-hidden="true">
                        <x-heroicon-o-user-circle class="tl-about-icon" width="24" height="24" />
                        <span>Therapist</span>
                    </div>
                    <div class="tl-connection-map__hub" aria-hidden="true">
                        <img class="tl-connection-map__hub-logo" src="{{ asset('Images/Logo-dashboards.png') }}" alt="TheraLink" decoding="async">
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--appointments" aria-hidden="true">
                        <x-heroicon-o-calendar-days class="tl-about-icon" width="24" height="24" />
                        <span>Appointments</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--records" aria-hidden="true">
                        <x-heroicon-o-identification class="tl-about-icon" width="24" height="24" />
                        <span>Records</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--sessions" aria-hidden="true">
                        <x-heroicon-o-clipboard-document-list class="tl-about-icon" width="24" height="24" />
                        <span>Sessions</span>
                    </div>
                    <div class="tl-connection-map__node tl-connection-map__node--support tl-connection-map__node--reports" aria-hidden="true">
                        <x-heroicon-o-document-chart-bar class="tl-about-icon" width="24" height="24" />
                        <span>Reports</span>
                    </div>
                </div>
            </div>
        </section>

        <div class="tl-thread-divider" aria-hidden="true">
            <span class="tl-thread-divider__dot"></span>
            <span class="tl-thread-divider__line"></span>
        </div>

        {{-- 2. Features — white; 6-card workspace grid + why-we-exist intro --}}
        <section id="capabilities" class="tl-about-section tl-about-capabilities" aria-labelledby="about-capabilities-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">What TheraLink organizes</p>
                    <h2 id="about-capabilities-heading">The essentials of a practice, organized around continuous care.</h2>
                    <p class="tl-about-section-heading__lead">
                        Important care should not depend on scattered paper and disconnected tools.
                        TheraLink replaces fragmented schedules and files with one structured workspace—so appointments, records, sessions, reports, and progress tell one coherent care story.
                    </p>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-calendar-days class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Appointments</h3>
                        <p>Keep the practice schedule clear through organized appointment views and workflows.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-identification class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Patient records</h3>
                        <p>Replace scattered paper files with structured, accessible patient information.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-clipboard-document-list class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Cases and sessions</h3>
                        <p>Follow each course of care through documented cases, sessions, and clinical details.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-document-chart-bar class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Reports</h3>
                        <p>Create clear case and session reports for appropriate patient access.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-arrow-trending-up class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Progress</h3>
                        <p>Maintain a dependable history of care and progress across visits.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-user-circle class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Patient access</h3>
                        <p>Give approved patients limited access to their files and available reports.</p>
                    </article>
                </div>
            </div>
        </section>

        <div class="tl-thread-divider" aria-hidden="true">
            <span class="tl-thread-divider__dot"></span>
            <span class="tl-thread-divider__line"></span>
        </div>

        {{-- 3. Trust — solid blue; consolidated privacy / responsibility --}}
        <section class="tl-about-section tl-about-trust" aria-labelledby="about-trust-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">Privacy and trust</p>
                    <h2 id="about-trust-heading">Technology should strengthen the care relationship—not stand between it.</h2>
                    <p class="tl-about-section-heading__lead">
                        The name TheraLink represents the dependable connection between therapist, patient, and the information that keeps care moving—with clear access, ownership, and report boundaries so sensitive care information stays with the right people.
                    </p>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three tl-about-trust__cards">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-shield-check class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Private by design</h3>
                        <p>Access stays appropriate to each user’s role and relationship to the patient—nothing more, by design.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-list-bullet class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Auditable activity</h3>
                        <p>Important actions leave a clear trail so practices can see who accessed or changed care information.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-document-check class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Clear permissions</h3>
                        <p>Patient report access and therapist ownership boundaries stay explicit—so information stays connected to the right context.</p>
                    </article>
                </div>
            </div>
        </section>

        <div class="tl-thread-divider" aria-hidden="true">
            <span class="tl-thread-divider__dot"></span>
            <span class="tl-thread-divider__line"></span>
        </div>

        {{-- 4. Who it's for — white; audience + availability --}}
        <section class="tl-about-section tl-about-audience" aria-labelledby="about-audience-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">Who it’s for</p>
                    <h2 id="about-audience-heading">One direction, beginning with physiotherapy.</h2>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three tl-about-audience__cards">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-user class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Solo therapists</h3>
                        <p>A clearer way to manage patients, appointments, sessions, and reports.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge tl-about-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-building-office-2 class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Growing practices</h3>
                        <p>A dependable structure for practices managing increasing clinical and administrative work.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-badge" aria-hidden="true">
                            <x-heroicon-o-user-group class="tl-about-icon" width="20" height="20" />
                        </div>
                        <h3>Multi-therapist clinics</h3>
                        <p>A foundation for coordinated practices where access and responsibilities remain clearly scoped.</p>
                    </article>
                </div>

                <p class="tl-about-audience__note">
                    <span>Current availability</span>
                    The first available clinical module is physiotherapy. Additional therapy disciplines will be introduced through dedicated modules as the platform develops.
                </p>
            </div>
        </section>

        <div class="tl-thread-divider" aria-hidden="true">
            <span class="tl-thread-divider__dot"></span>
            <span class="tl-thread-divider__line"></span>
        </div>

        {{-- 5. CTA — kept as-is --}}
        <section class="tl-about-section tl-about-final" aria-labelledby="about-final-heading">
            <div class="tl-about-container">
                <div class="tl-about-final__panel">
                    <div class="tl-about-final__connector" aria-hidden="true">
                        <span></span>
                        <span></span>
                    </div>
                    <div class="tl-about-final__copy">
                        <p class="tl-about-eyebrow">Start a conversation</p>
                        <h2 id="about-final-heading">Want to learn more about TheraLink?</h2>
                        <p>
                            Tell us about your therapy practice, and we will help you understand the current physiotherapy offering and TheraLink’s future direction.
                        </p>
                    </div>
                    <div class="tl-about-actions tl-about-final__actions">
                        <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary">Contact Us</a>
                        <a href="{{ url('/home') }}" class="tl-btn tl-btn--secondary">Back to Home</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    @include('partials.public-footer')
</body>
</html>
