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
    <meta property="og:url" content="https://theralink.cloud/policies">
    <meta property="og:image" content="https://theralink.cloud/Images/homepage.webp">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Policies &amp; Legal | TheraLink">
    <meta name="twitter:description" content="TheraLink privacy and platform policies — what we collect, how data is protected, and how to reach us with questions.">
    <meta name="twitter:image" content="https://theralink.cloud/Images/homepage.webp">
    <link rel="canonical" href="https://theralink.cloud/policies">
    <script type="application/ld+json" nonce="{{ $cspNonce }}">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": "TheraLink",
        "url": "https://theralink.cloud",
        "logo": "https://theralink.cloud/Images/Logo-dashboards.webp",
        {{-- add verified social/profile URLs here --}}
        "sameAs": []
    }
    </script>
    @include('partials.favicon')
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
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

        <section class="tl-policies-band tl-policies-band--legal" aria-labelledby="security-privacy-title">
            <div class="tl-policies-container">
                <div class="tl-policy-glance__heading tl-policy-glance__heading--legal">
                    <p class="tl-policies-eyebrow">Security &amp; privacy</p>
                    <h2 id="security-privacy-title">Security and privacy, in plain words</h2>
                    <p class="tl-policy-glance__lead tl-policy-glance__lead--legal">
                        No jargon, and no badges we haven&apos;t earned. Here is what is true for your patients&apos; records, and what happens when something goes wrong.
                    </p>
                </div>

                <section id="security-and-privacy" class="tl-legal-section tl-legal-section--major tl-legal-section--flush" aria-labelledby="security-privacy-title">
                    <div class="tl-policy-section-heading">
                        <h3>How your data is protected</h3>
                    </div>
                    <div class="tl-protection-list" aria-label="How TheraLink protects data">
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon" aria-hidden="true">
                                <x-heroicon-o-squares-2x2 class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>Isolation</h4>
                                <p>Every record is scoped to the therapist who created it. There&apos;s no shared pool, no cross-clinic search, no shared analytics that exposes one practice&apos;s patients to another.</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon tl-protection-item__icon--green" aria-hidden="true">
                                <x-heroicon-o-lock-closed class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>Encryption everywhere it matters</h4>
                                <p>Diagnoses, notes, medical and surgical history, and medications are encrypted at rest. Every patient, case, and session link uses an encrypted identifier, not a guessable number. Daily backups are encrypted end-to-end before they&apos;re stored.</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon" aria-hidden="true">
                                <x-heroicon-o-clipboard-document-check class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>Access and logging, not surveillance</h4>
                                <p>Sensitive actions are recorded in an audit trail — who viewed, exported, or changed what — but that log tracks what happened, not the clinical text itself. Even our own debugging tools have that content stripped out before it reaches them.</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon tl-protection-item__icon--green" aria-hidden="true">
                                <x-heroicon-o-folder class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>Private, access-controlled storage</h4>
                                <p>Documents and attachments live in access-controlled cloud storage, never a public folder.</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon" aria-hidden="true">
                                <x-heroicon-o-user-circle class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>Patient consent on linked records</h4>
                                <p>When a therapist links an existing patient rather than creating them directly, that patient has to approve access before anything is visible to them, and can decline.</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon tl-protection-item__icon--green" aria-hidden="true">
                                <x-heroicon-o-arrow-down-tray class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>Full portability, any time</h4>
                                <p>Therapists can request a full export of their clinical data. Patients can download their own case and session reports as PDFs whenever they want. Nothing is locked in.</p>
                            </div>
                        </article>
                    </div>

                    <div class="tl-policy-section-heading">
                        <h3>Common situations, straight answers</h3>
                    </div>
                    <script type="application/ld+json" nonce="{{ $cspNonce }}">
                    {
                        "@@context": "https://schema.org",
                        "@@type": "FAQPage",
                        "mainEntity": [
                            {
                                "@@type": "Question",
                                "name": "Lost or stolen device",
                                "acceptedAnswer": {
                                    "@@type": "Answer",
                                    "text": "Nothing is stored on the device. TheraLink runs in the browser, so a lost device exposes nothing on its own. Log in from another machine and, if you're worried, reset your password — that automatically signs out every other active session."
                                }
                            },
                            {
                                "@@type": "Question",
                                "name": "Forgotten password",
                                "acceptedAnswer": {
                                    "@@type": "Answer",
                                    "text": "Reset via a one-time code sent to your phone or email. Once you set a new password, every other session is signed out automatically."
                                }
                            },
                            {
                                "@@type": "Question",
                                "name": "A lapsed subscription",
                                "acceptedAnswer": {
                                    "@@type": "Answer",
                                    "text": "Your data isn't touched. Access narrows to your subscription and settings pages until you renew, and you can still request a full export at any time. Nothing is deleted for non-payment."
                                }
                            },
                            {
                                "@@type": "Question",
                                "name": "Leaving TheraLink",
                                "acceptedAnswer": {
                                    "@@type": "Answer",
                                    "text": "You can request a full data export before closing your account. We'll confirm the right next steps with you so your records are handled clearly and nothing important is lost."
                                }
                            }
                        ]
                    }
                    </script>
                    <div class="tl-scenario-accordion" aria-label="Security and account situations">
                        <details class="tl-scenario-disclosure">
                            <summary>Lost or stolen device</summary>
                            <p>Nothing is stored on the device. TheraLink runs in the browser, so a lost device exposes nothing on its own. Log in from another machine and, if you&apos;re worried, reset your password — that automatically signs out every other active session.</p>
                        </details>
                        <details class="tl-scenario-disclosure">
                            <summary>Forgotten password</summary>
                            <p>Reset via a one-time code sent to your phone or email. Once you set a new password, every other session is signed out automatically.</p>
                        </details>
                        <details class="tl-scenario-disclosure">
                            <summary>A lapsed subscription</summary>
                            <p>Your data isn&apos;t touched. Access narrows to your subscription and settings pages until you renew, and you can still request a full export at any time. Nothing is deleted for non-payment.</p>
                        </details>
                        <details class="tl-scenario-disclosure">
                            <summary>Leaving TheraLink</summary>
                            <p>You can request a full data export before closing your account. We&apos;ll confirm the right next steps with you so your records are handled clearly and nothing important is lost.</p>
                        </details>
                    </div>

                    <div class="tl-policy-section-heading">
                        <h3>What we won&apos;t do</h3>
                    </div>
                    <ul class="tl-policy-plain-list tl-policy-checklist">
                        <li>We don&apos;t sell or share patient data, not to advertisers, not to data brokers, not to anyone.</li>
                        <li>We don&apos;t let one clinic see into another&apos;s, with no shared analytics or cross-clinic benchmarking that exposes another practice&apos;s patients.</li>
                        <li>We don&apos;t put clinical content in front of support or engineering by default, because debugging tools are built to redact it first.</li>
                        <li>We don&apos;t skip encryption &ldquo;for now&rdquo;, with sensitive fields encrypted from day one for every practice, not as an optional upgrade.</li>
                    </ul>
                </section>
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
