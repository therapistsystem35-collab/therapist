<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A1F2E">
    <title>Policies &amp; Legal | TheraLink</title>
    <meta
        name="description"
        content="TheraLink privacy and platform policies — what we collect, how data is protected, and how to reach us with questions."
    >
    <meta property="og:type" content="website">
    <meta property="og:title" content="Policies &amp; Legal | TheraLink">
    <meta
        property="og:description"
        content="TheraLink privacy and platform policies — what we collect, how data is protected, and how to reach us with questions."
    >
    <meta property="og:url" content="{{ url('/policies') }}">
    <link rel="canonical" href="{{ url('/policies') }}">
    @include('partials.favicon')
    <link rel="preload" href="{{ asset('fonts/fraunces/fraunces-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/filament/filament/inter/inter-latin-wght-normal-NRMW37G5.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/policies.css') }}">
</head>
<body class="tl-policies-page">
    @include('partials.public-nav')

    <main id="main-content" class="tl-main tl-policies-main" tabindex="-1">
        <h1 id="policies-title" class="tl-visually-hidden">Policies &amp; Legal</h1>

{{-- At a glance — scannable policy summary --}}
        <section class="tl-policies-band tl-policies-band--glance" aria-labelledby="policy-glance-title">
            <div class="tl-policies-container">
                <div class="tl-policy-glance__heading">
                    <p class="tl-policies-eyebrow">At a glance</p>
                    <h2 id="policy-glance-title">The commitments that matter most.</h2>
                    <p class="tl-policy-glance__lead">
                        How TheraLink handles your data, access, and platform use.
                    </p>
                </div>

                <div class="tl-policy-glance__grid">
                    <article class="tl-policy-glance-card">
                        <div class="tl-policy-icon-badge" aria-hidden="true">
                            <x-heroicon-o-circle-stack class="tl-policies-icon" width="20" height="20" />
                        </div>
                        <h3>What we collect</h3>
                        <p>Account details, clinical records entered by authorized staff, and files uploaded to a patient record — what’s needed to run care workflows securely.</p>
                    </article>
                    <article class="tl-policy-glance-card">
                        <div class="tl-policy-icon-badge tl-policy-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-lock-closed class="tl-policies-icon" width="20" height="20" />
                        </div>
                        <h3>How records are protected</h3>
                        <p>Access is limited by role and care relationship. Data is encrypted in transit and at rest. Practices do not see each other’s records.</p>
                    </article>
                    <article class="tl-policy-glance-card">
                        <div class="tl-policy-icon-badge" aria-hidden="true">
                            <x-heroicon-o-building-office-2 class="tl-policies-icon" width="20" height="20" />
                        </div>
                        <h3>Software, not a provider</h3>
                        <p>TheraLink is practice-management software, not a healthcare provider. Physiotherapists remain responsible for clinical judgment and treatment decisions.</p>
                    </article>
                    <article class="tl-policy-glance-card">
                        <div class="tl-policy-icon-badge tl-policy-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-envelope class="tl-policies-icon" width="20" height="20" />
                        </div>
                        <h3>Privacy questions</h3>
                        <p>For access, correction, or deletion requests, email <a href="mailto:{{ config('contact.to_email') }}">{{ config('contact.to_email') }}</a> or use the <a href="{{ url('/contact') }}">contact form</a>.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="tl-policies-band tl-policies-band--contact" aria-labelledby="policies-contact-title">
            <div class="tl-policies-container">
                <div class="tl-policies-contact">
                    <div>
                        <p class="tl-policies-eyebrow">Contact</p>
                        <h2 id="policies-contact-title">Questions about these policies?</h2>
                        <p>Contact the TheraLink team with questions about privacy, platform use, or your account.</p>
                    </div>
                    <div class="tl-policies-contact__actions">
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
