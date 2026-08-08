<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A1F2E">
    <title>Policies &amp; Legal | TheraLink</title>
    <meta
        name="description"
        content="TheraLink privacy policy and terms of service — what we collect, who can access your data, how it is stored, and the rules for using the platform."
    >
    <meta property="og:type" content="website">
    <meta property="og:title" content="Policies &amp; Legal | TheraLink">
    <meta
        property="og:description"
        content="TheraLink privacy policy and terms of service — what we collect, who can access your data, how it is stored, and the rules for using the platform."
    >
    <meta property="og:url" content="{{ url('/policies') }}">
    <link rel="canonical" href="{{ url('/policies') }}">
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
        <header class="tl-policies-hero" aria-labelledby="policies-title">
            <div class="tl-policies-container tl-policies-hero__inner">
                <div class="tl-policies-hero__copy">
                    <p class="tl-policies-eyebrow">Policies &amp; Legal</p>
                    <h1 id="policies-title">Clear information about privacy, platform use, and data handling.</h1>
                    <p class="tl-policies-hero__lead">
                        This page covers TheraLink’s privacy policy and terms of service in plain language.
                    </p>
                </div>

                <div class="tl-policies-hero__icon" aria-hidden="true">
                    <x-heroicon-o-shield-check class="tl-policies-icon tl-policies-icon--hero" width="70" height="70" focusable="false" />
                    <span class="tl-policies-hero__icon-lock">
                        <x-heroicon-o-lock-closed class="tl-policies-icon tl-policies-icon--hero-lock" width="22" height="22" focusable="false" />
                    </span>
                </div>
            </div>
        </header>

        <div class="tl-thread-divider" aria-hidden="true">
            <span class="tl-thread-divider__dot"></span>
            <span class="tl-thread-divider__line"></span>
        </div>

        {{-- At a glance — blue-tint band; scannable summary only; full legal text unchanged below --}}
        <section class="tl-policies-band tl-policies-band--glance" aria-labelledby="policy-glance-title">
            <div class="tl-policies-container">
                <div class="tl-policy-glance__heading">
                    <p class="tl-policies-eyebrow">At a glance</p>
                    <h2 id="policy-glance-title">The commitments that matter most.</h2>
                    <p class="tl-policy-glance__lead">
                        Key points from the full privacy policy and terms below — a quick scan before the complete legal text.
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

        <div class="tl-thread-divider" aria-hidden="true">
            <span class="tl-thread-divider__dot"></span>
            <span class="tl-thread-divider__line"></span>
        </div>

        {{-- Document guide — green-tint band --}}
        <section class="tl-policies-band tl-policies-band--overview" aria-labelledby="policy-overview-title">
            <div class="tl-policies-container">
                <div class="tl-policy-overview__heading">
                    <p class="tl-policies-eyebrow">Document guide</p>
                    <h2 id="policy-overview-title">Privacy and terms, essentials only.</h2>
                </div>

                <div class="tl-policy-overview__grid tl-policy-overview__grid--pair">
                    <a class="tl-policy-overview-card" href="#information-we-collect">
                        <span class="tl-policy-overview-card__icon" aria-hidden="true"><x-heroicon-o-shield-check class="tl-policies-icon tl-policies-icon--card" width="25" height="25" /></span>
                        <span class="tl-policy-overview-card__copy">
                            <strong>Privacy Policy</strong>
                            <span>What we collect, who can see it, how it is protected, how long we keep it, and your choices.</span>
                            <span class="tl-policy-overview-card__link">Read the privacy policy <span aria-hidden="true">→</span></span>
                        </span>
                    </a>

                    <a class="tl-policy-overview-card" href="#terms-of-service">
                        <span class="tl-policy-overview-card__icon tl-policy-overview-card__icon--green" aria-hidden="true"><x-heroicon-o-clipboard-document-check class="tl-policies-icon tl-policies-icon--card" width="25" height="25" /></span>
                        <span class="tl-policy-overview-card__copy">
                            <strong>Terms of Service</strong>
                            <span>Account rules, subscriptions, acceptable use, and governing law.</span>
                            <span class="tl-policy-overview-card__link">Read the terms of service <span aria-hidden="true">→</span></span>
                        </span>
                    </a>
                </div>
            </div>
        </section>

        <div class="tl-thread-divider" aria-hidden="true">
            <span class="tl-thread-divider__dot"></span>
            <span class="tl-thread-divider__line"></span>
        </div>

        {{-- Full legal text — plain white/cream for long-form readability --}}
        <section class="tl-policies-band tl-policies-band--legal" aria-label="Full privacy policy and terms">
            <div class="tl-policies-container">
                <details class="tl-policy-mobile-toc">
                    <summary>Policies on this page</summary>
                    <nav aria-label="Policies on this page">
                        <a href="#who-we-are">Who Operates TheraLink</a>
                        <a href="#information-we-collect">What We Collect</a>
                        <a href="#who-can-see-it">Who Can See It</a>
                        <a href="#data-storage">How It Is Protected</a>
                        <a href="#data-retention">How Long We Keep It</a>
                        <a href="#third-parties">Third Parties</a>
                        <a href="#cookies">Cookies</a>
                        <a href="#security-incidents">Security Incidents</a>
                        <a href="#children-guardians">Guardians and Minors</a>
                        <a href="#policy-contact">Your Choices and Contact</a>
                        <a href="#terms-of-service">Terms of Service</a>
                    </nav>
                </details>

                <div class="tl-policy-layout">
                    <aside class="tl-policy-sidebar">
                        <nav class="tl-policy-toc" aria-label="Policies table of contents">
                            <p class="tl-policy-toc__title">On this page</p>
                            <ol>
                                <li><a href="#who-we-are">Who Operates TheraLink</a></li>
                                <li><a href="#information-we-collect">What We Collect</a></li>
                                <li><a href="#who-can-see-it">Who Can See It</a></li>
                                <li><a href="#data-storage">How It Is Protected</a></li>
                                <li><a href="#data-retention">How Long We Keep It</a></li>
                                <li><a href="#third-parties">Third Parties</a></li>
                                <li><a href="#cookies">Cookies</a></li>
                                <li><a href="#security-incidents">Security Incidents</a></li>
                                <li><a href="#children-guardians">Guardians and Minors</a></li>
                                <li><a href="#policy-contact">Your Choices and Contact</a></li>
                                <li><a href="#terms-of-service">Terms of Service</a></li>
                            </ol>
                        </nav>
                    </aside>

                    <article class="tl-legal-document" aria-label="TheraLink privacy policy and terms of service">
                    <section id="who-we-are" class="tl-legal-section">
                        <p class="tl-legal-section__eyebrow">Privacy Policy</p>
                        <h2>Who operates TheraLink</h2>
                        <p>
                            TheraLink is a physiotherapy practice-management platform available to clinics in Lebanon. The team behind TheraLink is responsible for the platform and the data handling described on this page.
                        </p>
                    </section>

                    <section id="privacy" class="tl-legal-section tl-legal-section--major">
                        <p class="tl-legal-section__eyebrow">Privacy Policy</p>
                        <h2>Privacy policy</h2>
                        <p class="tl-legal-lead">
                            This section explains what TheraLink collects, who can access it, how it is protected, how long it is kept, and what choices are available to you.
                        </p>
                    </section>

                    <section id="information-we-collect" class="tl-legal-section">
                        <h2>What data we collect</h2>
                        <p class="tl-legal-lead">
                            TheraLink collects the information needed to run accounts, deliver care workflows, and store practice files securely.
                        </p>
                        <ul>
                            <li><strong>Account information</strong> — names, email addresses, phone numbers, credentials, roles, subscription and billing details for admins and physiotherapists, and basic profile details for patients and linked guardians.</li>
                            <li><strong>Clinical and health data</strong> — patient records entered by authorized staff, including medical history, cases, sessions, assessments, notes, appointments, and generated reports.</li>
                            <li><strong>Uploaded files</strong> — documents and attachments you upload to a patient record, including file name, type, size, and storage metadata.</li>
                        </ul>
                    </section>

                    <section id="who-can-see-it" class="tl-legal-section">
                        <h2>Who can see your data</h2>
                        <p>
                            Access is limited by role and care relationship. Your treating physiotherapist can see the patients and records they are authorized to manage. TheraLink admins can access information only when needed for platform support, billing, security, or account administration.
                        </p>
                        <p>
                            Other patients, other physiotherapists, and unrelated account holders cannot see your clinical data. TheraLink does not expose one practice’s records to another practice’s users.
                        </p>
                        <p>
                            Patients and linked guardians see clinical reports through the patient portal only after the patient or guardian approves a report-access request from their therapist. A request that is not answered is automatically declined after 7 days, and the therapist can send a new request later.
                        </p>
                    </section>

                    <section id="data-storage" class="tl-legal-section">
                        <h2>How your data is protected</h2>
                        <p>
                            Application data and uploaded files are stored on secure, encrypted cloud infrastructure.
                        </p>
                        <p>
                            Data is encrypted in transit and at rest as part of TheraLink’s platform controls, including password hashing, role checks, and authorized download links for files.
                        </p>
                    </section>

                    <section id="data-retention" class="tl-legal-section">
                        <h2>How long we keep data</h2>
                        <p class="tl-legal-lead">
                            TheraLink keeps data only as long as it is needed for care records, account administration, and legal obligations. Every period below is a proposed default and must be confirmed before this policy is final.
                        </p>
                        <ul>
                            <li><strong>Account records</strong> — kept while the account is active. After an account is closed, identity and account records are deleted or anonymized within a limited period, as confirmed in the final policy.</li>
                            <li><strong>Clinical records</strong> — kept while the treating practice’s subscription is active. Clinical records belong to the practice, and professional recordkeeping rules may require the practice to keep them for longer minimum periods.</li>
                            <li><strong>When a practice ends its subscription</strong> — the practice can export its records for a limited window after termination. After the export window closes, records are deleted from live systems within a limited period, as confirmed in the final policy.</li>
                            <li><strong>Audit logs</strong> — records of who accessed or changed data are kept for a limited period to support security and accountability.</li>
                            <li><strong>Operational logs</strong> — technical logs are kept for a limited period, as confirmed in the final policy.</li>
                            <li><strong>Contact form messages</strong> — delivered by email and kept in the support mailbox for a limited period, as confirmed in the final policy.</li>
                        </ul>
                    </section>

                    <section id="third-parties" class="tl-legal-section">
                        <h2>Third parties we use</h2>
                        <p>TheraLink uses a small number of service providers to operate the platform:</p>
                        <ul>
                            <li><strong>Twilio</strong> — WhatsApp messages and one-time codes for account activation and security notices.</li>
                            <li><strong>Cloudflare Turnstile</strong> — bot protection on the sign-in, account-activation, and password-recovery forms.</li>
                            <li><strong>Mailtrap</strong> <mark class="tl-policy-marker">[PROPOSED — confirm email provider]</mark> — outbound email for contact enquiries, account messages, and recovery flows where email is used.</li>
                        </ul>
                        <p>
                            These providers process data only to deliver the service. TheraLink does not sell personal information to advertisers and does not use your clinical data for advertising.
                        </p>
                    </section>

                    <section id="cookies" class="tl-legal-section">
                        <h2>Cookies</h2>
                        <p>
                            TheraLink uses essential cookies only. There are no analytics, advertising, or tracking cookies, so no cookie consent banner is shown.
                        </p>
                        <div class="tl-table-wrap" tabindex="0" role="region" aria-label="Cookies used by TheraLink">
                            <table>
                                <thead>
                                    <tr>
                                        <th scope="col">Cookie</th>
                                        <th scope="col">What it does</th>
                                        <th scope="col">How long it lasts</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th scope="row">Session cookie</th>
                                        <td>Keeps you signed in to your account</td>
                                        <td>Expires after a period of inactivity</td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><code>XSRF-TOKEN</code></th>
                                        <td>Protects forms against request forgery</td>
                                        <td>Same lifetime as the session</td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Cloudflare Turnstile</th>
                                        <td>Distinguishes people from bots on sign-in, activation, and password-recovery forms</td>
                                        <td>Set and managed by Cloudflare <mark class="tl-policy-marker">[PROPOSED — confirm configuration]</mark></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section id="security-incidents" class="tl-legal-section">
                        <h2>Security incidents</h2>
                        <p>
                            If we identify a security incident affecting personal or clinical data, we contain and investigate it, then notify the affected practices and account holders without undue delay — our target is within <mark class="tl-policy-marker">[PROPOSED — confirm: 72 hours]</mark> of confirming the incident — including what happened, what data was involved, and what we are doing about it. Where notification to an authority is legally required, we make it within the required timeframe.
                        </p>
                    </section>

                    <section id="children-guardians" class="tl-legal-section">
                        <h2>Guardian and minor accounts</h2>
                        <p>
                            Where a patient is a minor, a linked guardian may manage portal access and supported account actions for that child’s relationship with their physiotherapist.
                        </p>
                        <p>
                            A guardian can only see and act for the child relationships linked to their account. Guardians cannot view other guardians’ children or unrelated patient records.
                        </p>
                    </section>

                    <section id="policy-contact" class="tl-legal-section">
                        <h2>Access, deletion, and contact</h2>
                        <p>
                            You may request access to personal information we hold about you, ask us to correct inaccurate details, or request deletion where applicable law and your care record allow it. Some clinical records may need to be handled through your physiotherapist or clinic because they manage the care relationship.
                        </p>
                        <dl class="tl-confirmation-list">
                            <div>
                                <dt>Privacy and data requests</dt>
                                <dd><a href="mailto:{{ config('contact.to_email') }}">{{ config('contact.to_email') }}</a></dd>
                            </div>
                            <div>
                                <dt>General support</dt>
                                <dd><a href="{{ url('/contact') }}">TheraLink contact form</a></dd>
                            </div>
                        </dl>
                    </section>

                    <section id="terms-of-service" class="tl-legal-section tl-legal-section--major">
                        <p class="tl-legal-section__eyebrow">Terms of Service</p>
                        <h2>Rules for using TheraLink</h2>

                        <h3>Accounts and acceptance</h3>
                        <p>
                            TheraLink accounts are created by invitation — there is no public sign-up. Admins create therapist accounts; therapists or admins create patient and guardian accounts linked to a practice. By activating your account, or by signing in and using the platform, you accept these terms — for guardian accounts, on behalf of the patient you are authorized to represent. <mark class="tl-policy-marker">[PROPOSED — confirm acceptance mechanics]</mark>
                        </p>

                        <h3>Clinical record ownership</h3>
                        <p>
                            Clinical records entered in TheraLink belong to the physiotherapist and clinic responsible for the patient’s care. TheraLink provides the software to store and manage those records but does not claim ownership of patient clinical content.
                        </p>

                        <h3>Subscriptions and billing</h3>
                        <p>
                            Therapist access is provided through a subscription plan managed by TheraLink admins, including plan limits, renewal periods, and payment status. If a subscription is unpaid or expires, access may be restricted until billing is resolved. Plan details and pricing are confirmed when your account is set up.
                        </p>

                        <h3>Cancellation and refunds</h3>
                        <p>
                            <mark class="tl-policy-marker">[PROPOSED — confirm]</mark> Subscriptions run for the agreed billing period (for example 1 or 12 months). Cancelling stops the next renewal; access continues until the end of the period already paid. Amounts already paid are not refunded for partial or unused periods, except where a billing error occurred or applicable law requires a refund. Exporting your records after termination is described in <a href="#data-retention">How long we keep data</a>.
                        </p>

                        <h3>Protect your account</h3>
                        <p>
                            Do not share your login credentials. Use TheraLink only for authorized care, practice, or administrative purposes. Do not attempt to access another user’s account, patient record, or file without permission, and do not misuse, disrupt, or interfere with the platform.
                        </p>

                        <h3>Suspension</h3>
                        <p>
                            TheraLink may suspend or deactivate accounts for abuse, non-payment, security risk, or violations of these terms. We may also revoke active sessions when needed to protect the service or its users.
                        </p>

                        <h3>Medical decisions</h3>
                        <p>
                            TheraLink is practice-management software, not a healthcare provider. Physiotherapists remain responsible for clinical judgment, treatment decisions, and the accuracy of records they create. TheraLink is not liable for medical decisions made using the platform.
                        </p>

                        <h3>Governing law and courts</h3>
                        <p>
                            These terms are governed by the laws of <strong>Lebanon</strong>, and the courts of <mark class="tl-policy-marker">[PLACEHOLDER — city, e.g. Beirut]</mark>, Lebanon have jurisdiction over any dispute. <mark class="tl-policy-marker">[PROPOSED — confirm]</mark>
                        </p>

                        <h3>Changes to this document</h3>
                        <p>
                            We announce updates to this page by changing the “Last updated” date above. Material changes are announced to account holders in advance through the platform or by message, with at least <mark class="tl-policy-marker">[PROPOSED — confirm: 30 days]</mark> notice before they take effect.
                        </p>

                        <h3>Contact</h3>
                        <p>
                            For support or questions about these terms, contact us at
                            <a href="mailto:{{ config('contact.to_email') }}">{{ config('contact.to_email') }}</a>
                            or through the <a href="{{ url('/contact') }}">TheraLink contact form</a>.
                        </p>
                    </section>
                </article>
                </div>
            </div>
        </section>

        <div class="tl-thread-divider" aria-hidden="true">
            <span class="tl-thread-divider__dot"></span>
            <span class="tl-thread-divider__line"></span>
        </div>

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

    <script src="{{ asset('js/filament/public/policies.js') }}" nonce="{{ $cspNonce }}"></script>
    @include('partials.public-footer')
</body>
</html>
