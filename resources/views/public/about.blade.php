<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#EBF5EE">
    <title>About TheraLink | Connected care for therapy practices</title>
    <meta
        name="description"
        content="Learn why TheraLink was created to help therapy practices organize appointments, patient records, sessions, reports, and progress in one connected workspace. Launching first with physiotherapy."
    >
    <meta property="og:type" content="website">
    <meta property="og:title" content="About TheraLink | Connected care for therapy practices">
    <meta
        property="og:description"
        content="Learn why TheraLink was created to help therapy practices organize appointments, patient records, sessions, reports, and progress in one connected workspace. Launching first with physiotherapy."
    >
    <meta property="og:url" content="{{ url('/about') }}">
    <link rel="canonical" href="{{ url('/about') }}">
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/about.css') }}">
</head>
<body class="tl-about-page">
    @include('partials.public-nav')

    <main id="main-content" class="tl-main tl-about-main" tabindex="-1">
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
                    <svg class="tl-connection-map__paths" viewBox="0 0 620 520" aria-hidden="true" focusable="false">
                        <defs>
                            <linearGradient id="about-connection-gradient" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0" stop-color="#207FBF" />
                                <stop offset="1" stop-color="#4CAF93" />
                            </linearGradient>
                        </defs>
                        <path class="tl-connection-map__main-path" d="M126 105 C214 126 216 208 310 260 C406 311 414 395 500 414" />
                        <path class="tl-connection-map__main-path" d="M500 105 C412 126 406 208 310 260 C218 311 214 395 126 414" />
                        <path class="tl-connection-map__support-path" d="M310 260 C310 174 310 135 310 86" />
                        <path class="tl-connection-map__support-path" d="M310 260 C398 260 446 260 512 260" />
                        <path class="tl-connection-map__support-path" d="M310 260 C310 348 310 382 310 432" />
                        <path class="tl-connection-map__support-path" d="M310 260 C224 260 174 260 108 260" />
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
                        <span class="tl-connection-map__hub-mark">TL</span>
                        <strong>TheraLink</strong>
                        <small>Connected care</small>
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

        <section class="tl-about-section tl-about-story" aria-labelledby="about-story-heading">
            <div class="tl-about-container tl-about-story__grid">
                <div class="tl-about-story__copy">
                    <p class="tl-about-eyebrow">Why TheraLink exists</p>
                    <h2 id="about-story-heading">Important care should not depend on scattered paper and disconnected tools.</h2>
                    <p>
                        Therapy practices often manage appointments, clinical details, progress, reports, and follow-up across paper records, spreadsheets, and separate communication channels. This makes continuity harder for professionals and less clear for patients.
                    </p>
                    <p>
                        TheraLink was created to bring that work into one structured digital environment—so therapists can spend less time reconstructing information and more time focusing on care.
                    </p>
                </div>

                <div class="tl-workflow-shift" role="group" aria-label="A comparison of disconnected practice work and connected work with TheraLink">
                    <article class="tl-workflow-shift__panel tl-workflow-shift__panel--before">
                        <div class="tl-workflow-shift__heading">
                            <span class="tl-workflow-shift__status" aria-hidden="true"></span>
                            <h3>Before TheraLink</h3>
                        </div>
                        <ul>
                            <li>Paper records</li>
                            <li>Separate schedules</li>
                            <li>Fragmented information</li>
                            <li>Difficult progress tracking</li>
                        </ul>
                    </article>
                    <div class="tl-workflow-shift__arrow" aria-hidden="true">
                        <x-heroicon-o-arrow-right class="tl-about-icon" width="20" height="20" />
                    </div>
                    <article class="tl-workflow-shift__panel tl-workflow-shift__panel--after">
                        <div class="tl-workflow-shift__heading">
                            <span class="tl-workflow-shift__status" aria-hidden="true"></span>
                            <h3>With TheraLink</h3>
                        </div>
                        <ul>
                            <li>Structured patient records</li>
                            <li>Connected appointments and sessions</li>
                            <li>Clear reports</li>
                            <li>Continuous progress history</li>
                        </ul>
                    </article>
                </div>
            </div>
        </section>

        <section class="tl-about-section tl-about-mission" aria-label="TheraLink mission and vision">
            <div class="tl-about-container tl-about-mission__grid">
                <article class="tl-about-feature-card tl-about-feature-card--mission">
                    <div class="tl-about-icon-wrap" aria-hidden="true">
                        <x-heroicon-o-map class="tl-about-icon" width="24" height="24" />
                    </div>
                    <p class="tl-about-eyebrow">Our mission</p>
                    <h2>Give every therapy practice a calmer way to organize care.</h2>
                    <p>
                        TheraLink’s mission is to make essential clinical and administrative work clearer, more structured, and easier to follow from first contact through ongoing care.
                    </p>
                </article>
                <article class="tl-about-feature-card tl-about-feature-card--vision">
                    <div class="tl-about-icon-wrap" aria-hidden="true">
                        <x-heroicon-o-globe-alt class="tl-about-icon" width="24" height="24" />
                    </div>
                    <p class="tl-about-eyebrow">Our vision</p>
                    <h2>A connected care experience across therapy disciplines.</h2>
                    <p>
                        We are building toward a platform where therapy professionals can work within discipline-specific tools while patients experience one dependable and understandable care journey.
                    </p>
                </article>
            </div>
        </section>

        <section id="capabilities" class="tl-about-section tl-about-capabilities" aria-labelledby="about-capabilities-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">One connected workspace</p>
                    <h2 id="about-capabilities-heading">The essentials of a practice, organized around continuous care.</h2>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-calendar-days class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Appointments</h3>
                        <p>Keep the practice schedule clear through organized appointment views and workflows.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-identification class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Patient records</h3>
                        <p>Replace scattered paper files with structured, accessible patient information.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-clipboard-document-list class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Cases and sessions</h3>
                        <p>Follow each course of care through documented cases, sessions, and clinical details.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-document-chart-bar class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Reports</h3>
                        <p>Create clear case and session reports for appropriate patient access.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-arrow-trending-up class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Progress</h3>
                        <p>Maintain a dependable history of care and progress across visits.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-user-circle class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Patient access</h3>
                        <p>Give approved patients limited access to their files and available reports.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="tl-about-section tl-about-link" aria-labelledby="about-link-heading">
            <div class="tl-about-container tl-about-link__layout">
                <div class="tl-about-link__copy">
                    <p class="tl-about-eyebrow">The link in TheraLink</p>
                    <h2 id="about-link-heading">Technology should strengthen the care relationship—not stand between it.</h2>
                    <p>
                        The name TheraLink represents the dependable connection between the therapist, the patient, and the information that keeps care moving.
                    </p>
                </div>

                <div class="tl-about-link__mark" aria-hidden="true">
                    <span class="tl-about-link__ring tl-about-link__ring--blue"></span>
                    <span class="tl-about-link__ring tl-about-link__ring--green"></span>
                </div>

                <div class="tl-about-link__principles" role="group" aria-label="Three principles represented by the TheraLink name">
                    <div class="tl-about-link__principle">
                        <span>01</span>
                        <strong>Clear information</strong>
                    </div>
                    <div class="tl-about-link__principle">
                        <span>02</span>
                        <strong>Continuous progress</strong>
                    </div>
                    <div class="tl-about-link__principle">
                        <span>03</span>
                        <strong>Human-centered care</strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="tl-about-section tl-about-principles" aria-labelledby="about-principles-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">How we build</p>
                    <h2 id="about-principles-heading">Designed to remain clear when clinical work becomes complex.</h2>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--four">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-squares-2x2 class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Structured by default</h3>
                        <p>Information belongs in predictable, understandable places.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-shield-check class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Private by design</h3>
                        <p>Access should remain appropriate to each user’s role and relationship to the patient.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-arrow-path class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Continuous across visits</h3>
                        <p>Appointments, sessions, records, and reports should tell one coherent care story.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-heart class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Calm to use</h3>
                        <p>The interface should support clinical attention instead of competing with it.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="tl-about-section tl-about-audience" aria-labelledby="about-audience-heading">
            <div class="tl-about-container">
                <div class="tl-about-section-heading">
                    <p class="tl-about-eyebrow">Built to grow</p>
                    <h2 id="about-audience-heading">One direction, beginning with physiotherapy.</h2>
                </div>

                <div class="tl-about-card-grid tl-about-card-grid--three tl-about-audience__cards">
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-user class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Solo therapists</h3>
                        <p>A clearer way to manage patients, appointments, sessions, and reports.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-building-office-2 class="tl-about-icon" width="24" height="24" />
                        </div>
                        <h3>Growing practices</h3>
                        <p>A dependable structure for practices managing increasing clinical and administrative work.</p>
                    </article>
                    <article class="tl-about-card">
                        <div class="tl-about-icon-wrap" aria-hidden="true">
                            <x-heroicon-o-user-group class="tl-about-icon" width="24" height="24" />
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

        <section class="tl-about-section tl-about-trust" aria-labelledby="about-trust-heading">
            <div class="tl-about-container tl-about-trust__grid">
                <div class="tl-about-trust__copy">
                    <p class="tl-about-eyebrow">Trust and responsibility</p>
                    <h2 id="about-trust-heading">Sensitive care information deserves thoughtful handling.</h2>
                    <p>
                        TheraLink is built around clear access, ownership, and patient-report boundaries so that care information remains connected to the right people and context.
                    </p>
                </div>

                <ul class="tl-about-trust__list">
                    <li>
                        <x-heroicon-o-key class="tl-about-icon" width="24" height="24" aria-hidden="true" />
                        <span>Role-scoped access</span>
                    </li>
                    <li>
                        <x-heroicon-o-folder-open class="tl-about-icon" width="24" height="24" aria-hidden="true" />
                        <span>Structured patient records</span>
                    </li>
                    <li>
                        <x-heroicon-o-list-bullet class="tl-about-icon" width="24" height="24" aria-hidden="true" />
                        <span>Auditable activity</span>
                    </li>
                    <li>
                        <x-heroicon-o-document-check class="tl-about-icon" width="24" height="24" aria-hidden="true" />
                        <span>Clear patient report permissions</span>
                    </li>
                    <li>
                        <x-heroicon-o-arrows-right-left class="tl-about-icon" width="24" height="24" aria-hidden="true" />
                        <span>Appropriate therapist ownership boundaries</span>
                    </li>
                </ul>
            </div>
        </section>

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
