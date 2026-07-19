<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Policies | TheraLink</title>
    <meta name="description" content="TheraLink policies and legal information for physiotherapy practices and patients.">
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/policies.css') }}">
</head>
<body>
    @include('partials.public-nav')

    <main id="main-content" class="tl-main tl-main--page">
        <section class="tl-section tl-section--page-hero">
            <div class="tl-section__heading">
                <p class="tl-kicker">Policies</p>
                <h1>Legal and privacy information</h1>
            </div>

            <div class="tl-notice" role="status">
                <strong>Placeholder</strong> — the content on this page is pending legal review and is not the final policy. Do not rely on it for legal or compliance purposes.
            </div>
        </section>

        <section class="tl-section tl-section--policy-list">
            <div class="tl-policy-grid">
                <article class="tl-panel" id="privacy">
                    <p class="tl-kicker">Privacy Policy</p>
                    <h2>How TheraLink handles information</h2>
                    <p>
                        [PLACEHOLDER — privacy policy pending legal review.] This section will describe what data TheraLink collects, how it is used, how it is stored, and the rights of users. It will be written and reviewed by Najdi or qualified counsel before publication.
                    </p>
                </article>

                <article class="tl-panel" id="terms">
                    <p class="tl-kicker">Terms of Service</p>
                    <h2>Terms that govern use of the platform</h2>
                    <p>
                        [PLACEHOLDER — terms of service pending legal review.] This section will set out the agreement between TheraLink and its users, including acceptable use, account responsibilities, and limitation of liability. It will be written and reviewed by Najdi or qualified counsel before publication.
                    </p>
                </article>

                <article class="tl-panel" id="phi">
                    <p class="tl-kicker">Data Handling / PHI</p>
                    <h2>Protected health information</h2>
                    <p>
                        [PLACEHOLDER — data handling and PHI clauses pending legal review.] This section will describe how TheraLink stores, encrypts, and limits access to sensitive medical and patient data. It will be written and reviewed by Najdi or qualified counsel before publication.
                    </p>
                </article>

                <article class="tl-panel" id="cookies">
                    <p class="tl-kicker">Cookies</p>
                    <h2>Cookies and similar technologies</h2>
                    <p>
                        [PLACEHOLDER — cookie policy pending legal review.] This section will describe any cookies, analytics, or tracking technologies used by TheraLink. It will be written and reviewed by Najdi or qualified counsel before publication.
                    </p>
                </article>
            </div>
        </section>

        <section class="tl-section tl-section--cta">
            <div class="tl-cta">
                <div>
                    <p class="tl-kicker">Questions?</p>
                    <h2>Contact us about these policies.</h2>
                    <p>We will be happy to answer questions once the final policies are published.</p>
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
