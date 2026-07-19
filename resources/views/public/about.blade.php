<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>About Us | TheraLink</title>
    <meta name="description" content="TheraLink is a calm workspace for physiotherapy practices that keeps patient relationships, sessions, and records connected.">
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/about.css') }}">
</head>
<body>
    @include('partials.public-nav')

    <main id="main-content" class="tl-main tl-main--page">
        <section class="tl-section tl-section--page-hero">
            <div class="tl-section__heading">
                <p class="tl-kicker">About TheraLink</p>
                <h1>A trusted workspace for physiotherapy practices.</h1>
            </div>
        </section>

        <section class="tl-section tl-section--story">
            <div class="tl-story-grid">
                <article class="tl-panel">
                    <p class="tl-kicker">Our mission</p>
                    <h2>Keep care connected from first contact through recovery.</h2>
                    <p>
                        [DRAFT — Najdi to replace with the real mission.] TheraLink exists to give physiotherapy practices a calm, organized place to manage the relationship between therapist and patient. Every session, message, and progress note stays in one continuous story instead of being scattered across paper cards, messages, and spreadsheets.
                    </p>
                </article>

                <article class="tl-panel">
                    <p class="tl-kicker">What TheraLink does</p>
                    <h2>One workspace for sessions, records, and communication.</h2>
                    <p>
                        [DRAFT — Najdi to replace with the real product story.] TheraLink brings appointments, clinical notes, patient messages, and progress tracking into a single, readable workspace. Therapists see what matters at a glance; patients know where to look between visits.
                    </p>
                </article>

                <article class="tl-panel">
                    <p class="tl-kicker">Who it is for</p>
                    <h2>Built for physiotherapy practices and the patients they serve.</h2>
                    <p>
                        [DRAFT — Najdi to replace with the real audience story.] Whether you are a solo physiotherapist or a multi-clinician clinic, TheraLink is designed to keep your practice coherent and your patient relationships clear. Patients get a calm, private portal to view their own care journey.
                    </p>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--cta">
            <div class="tl-cta">
                <div>
                    <p class="tl-kicker">Get in touch</p>
                    <h2>Want to learn more about TheraLink?</h2>
                    <p>Reach out and we will help you find the right setup for your practice.</p>
                </div>
                <div class="tl-cta__actions">
                    <a href="{{ url('/contact') }}" class="tl-btn tl-btn--primary">Contact Us</a>
                    <a href="{{ url('/home') }}" class="tl-btn tl-btn--secondary">Back to Home</a>
                </div>
            </div>
        </section>
    </main>

    @include('partials.public-footer')
</body>
</html>
