<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A1F2E">
    <title>Contact Us | TheraLink</title>
    <meta name="description" content="Contact TheraLink about platform access, plans, account help, product questions, privacy, security, or feedback.">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Contact Us | TheraLink">
    <meta property="og:description" content="Contact TheraLink about platform access, plans, account help, product questions, privacy, security, or feedback.">
    <meta property="og:url" content="{{ url('/contact') }}">
    <link rel="canonical" href="{{ url('/contact') }}">
    <link rel="preload" href="{{ asset('fonts/fraunces/fraunces-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/filament/filament/inter/inter-latin-wght-normal-NRMW37G5.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/contact.css') }}">
    <link rel="stylesheet" href="{{ asset('css/public/contact-phone-picker.css') }}">
    <script src="{{ asset('js/shared/flag-searchable-select.js') }}" defer></script>
    <script src="{{ asset('js/filament/public/contact.js') }}" defer></script>
</head>
<body class="tl-contact-page">
    @include('partials.public-nav')

    @php
        $values = $formValues ?? [];
        $visibleContactError = session('contact_error') ?? ($contactError ?? null);
    @endphp

    <main id="main-content" class="tl-main tl-contact-main" tabindex="-1">
        <section class="tl-contact-section" aria-labelledby="contact-form-heading">
            <div class="tl-contact-container">
                <header class="tl-contact-header">
                    <p class="tl-contact-eyebrow">Contact</p>
                    <h1 id="contact-form-heading" class="tl-contact-page-title">How can we help?</h1>
                    <p class="tl-contact-header__lead">Send a message about access, plans, or the platform. We read every enquiry.</p>
                </header>

                <div class="tl-contact-grid">
                <div class="tl-contact-panel">
                    @if (session('contact_success'))
                        <div class="tl-contact-alert tl-contact-alert--success" role="status" aria-live="polite" tabindex="-1" data-contact-feedback>
                            <x-heroicon-o-check-circle class="tl-contact-icon" width="20" height="20" aria-hidden="true" />
                            <p>{{ session('contact_success') }}</p>
                        </div>
                    @endif

                    @if ($visibleContactError)
                        <div class="tl-contact-alert tl-contact-alert--error" role="alert" aria-live="assertive" tabindex="-1" data-contact-feedback>
                            <x-heroicon-o-exclamation-triangle class="tl-contact-icon" width="20" height="20" aria-hidden="true" />
                            <p>
                                {{ $visibleContactError }}
                                <a href="mailto:{{ $contactEmail }}">Email {{ $contactEmail }}</a>
                            </p>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div
                            id="contact-validation-summary"
                            class="tl-contact-alert tl-contact-alert--error tl-contact-validation-summary"
                            role="alert"
                            aria-labelledby="contact-validation-heading"
                            tabindex="-1"
                            data-validation-summary
                        >
                            <x-heroicon-o-exclamation-triangle class="tl-contact-icon" width="20" height="20" aria-hidden="true" />
                            <div>
                                <h3 id="contact-validation-heading">Please check the highlighted fields.</h3>
                                <ul>
                                    @foreach ($errors->keys() as $field)
                                        @php
                                            $fieldLabels = [
                                                'name' => 'Name',
                                                'email' => 'Email address',
                                                'phone' => 'Phone number',
                                                'enquiry_type' => 'Enquiry type',
                                                'subject' => 'Subject',
                                                'message' => 'Message',
                                            ];
                                        @endphp
                                        @if (isset($fieldLabels[$field]))
                                            <li><a href="#contact-{{ str_replace('_', '-', $field) }}">{{ $errors->first($field) }}</a></li>
                                        @endif
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('contact.store') }}" class="tl-contact-form" data-contact-form>
                        @csrf
                        <input type="hidden" name="_contact_token" value="{{ $formToken }}">

                        <div class="tl-contact-honeypot" aria-hidden="true">
                            <label for="contact-website">Leave this field empty</label>
                            <input id="contact-website" type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true">
                        </div>

                        <div class="tl-contact-field-row">
                            <div class="tl-contact-field">
                                <label for="contact-name">Name <span aria-hidden="true">*</span></label>
                                <input
                                    id="contact-name"
                                    type="text"
                                    name="name"
                                    value="{{ old('name', $values['name'] ?? '') }}"
                                    minlength="2"
                                    maxlength="120"
                                    required
                                    aria-required="true"
                                    autocomplete="name"
                                    @if ($errors->has('name')) aria-describedby="contact-name-error" @endif
                                    @error('name') aria-invalid="true" @enderror
                                >
                                <p
                                    id="contact-name-error"
                                    class="tl-contact-field__feedback"
                                    data-field-feedback="name"
                                    aria-live="polite"
                                >{{ $errors->first('name') }}</p>
                            </div>

                            <div class="tl-contact-field">
                                <label for="contact-email">Email <span aria-hidden="true">*</span></label>
                                <input
                                    id="contact-email"
                                    type="email"
                                    name="email"
                                    value="{{ old('email', $values['email'] ?? '') }}"
                                    maxlength="254"
                                    required
                                    aria-required="true"
                                    autocomplete="email"
                                    inputmode="email"
                                    @if ($errors->has('email')) aria-describedby="contact-email-error" @endif
                                    @error('email') aria-invalid="true" @enderror
                                >
                                <p
                                    id="contact-email-error"
                                    class="tl-contact-field__feedback"
                                    data-field-feedback="email"
                                    aria-live="polite"
                                >{{ $errors->first('email') }}</p>
                            </div>
                        </div>

                        <div class="tl-contact-field-row">
                            <div class="tl-contact-field">
                                <label for="contact-phone">Phone number <span class="tl-contact-optional">Optional</span></label>
                                <x-phone-country-input-static
                                    id="contact-phone"
                                    name="phone"
                                    :value="old('phone', $values['phone'] ?? '')"
                                    class=""
                                    describedby="{{ $errors->has('phone') ? 'contact-phone-error' : 'contact-phone-hint' }}"
                                    :invalid="$errors->has('phone')"
                                />
                                <p id="contact-phone-hint" class="tl-contact-field__hint">Optional. Include a country code if you expect a call back.</p>
                                <p
                                    id="contact-phone-error"
                                    class="tl-contact-field__feedback"
                                    data-field-feedback="phone"
                                    aria-live="polite"
                                >{{ $errors->first('phone') }}</p>
                            </div>

                            <div class="tl-contact-field">
                                <label for="contact-enquiry-type">Enquiry type <span aria-hidden="true">*</span></label>
                                <select
                                    id="contact-enquiry-type"
                                    name="enquiry_type"
                                    required
                                    aria-required="true"
                                    @if ($errors->has('enquiry_type')) aria-describedby="contact-enquiry-type-error" @endif
                                    @error('enquiry_type') aria-invalid="true" @enderror
                                >
                                    <option value="">Choose an enquiry type</option>
                                    @foreach ($enquiryTypes as $value => $label)
                                        <option value="{{ $value }}" @selected(old('enquiry_type', $values['enquiry_type'] ?? '') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <p
                                    id="contact-enquiry-type-error"
                                    class="tl-contact-field__feedback"
                                    data-field-feedback="enquiry_type"
                                    aria-live="polite"
                                >{{ $errors->first('enquiry_type') }}</p>
                            </div>
                        </div>

                        <div class="tl-contact-field">
                            <label for="contact-subject">Subject <span aria-hidden="true">*</span></label>
                            <input
                                id="contact-subject"
                                type="text"
                                name="subject"
                                value="{{ old('subject', $values['subject'] ?? '') }}"
                                minlength="3"
                                maxlength="150"
                                required
                                aria-required="true"
                                @if ($errors->has('subject')) aria-describedby="contact-subject-error" @endif
                                @error('subject') aria-invalid="true" @enderror
                            >
                            <p
                                id="contact-subject-error"
                                class="tl-contact-field__feedback"
                                data-field-feedback="subject"
                                aria-live="polite"
                            >{{ $errors->first('subject') }}</p>
                        </div>

                        <div class="tl-contact-field">
                            <label for="contact-message">Message <span aria-hidden="true">*</span></label>
                            <textarea
                                id="contact-message"
                                name="message"
                                rows="5"
                                minlength="20"
                                maxlength="5000"
                                required
                                aria-required="true"
                                aria-describedby="{{ $errors->has('message') ? 'contact-message-error contact-privacy-note' : 'contact-privacy-note' }}"
                                @error('message') aria-invalid="true" @enderror
                            >{{ old('message', $values['message'] ?? '') }}</textarea>
                            <p
                                id="contact-message-error"
                                class="tl-contact-field__feedback"
                                data-field-feedback="message"
                                aria-live="polite"
                            >{{ $errors->first('message') }}</p>
                        </div>

                        <p id="contact-privacy-note" class="tl-contact-privacy-note">
                            Do not include urgent medical details or clinical records.
                            <a href="{{ url('/policies') }}#privacy">Privacy</a>
                        </p>

                        <button type="submit" class="tl-btn tl-btn--primary tl-contact-submit" data-contact-submit>
                            <span class="tl-contact-submit__spinner" data-submit-spinner hidden aria-hidden="true">
                                <svg viewBox="0 0 16 16" width="16" height="16" fill="none">
                                    <circle class="tl-contact-submit__spinner-ring" cx="8" cy="8" r="6.25"
                                        stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                        stroke-dasharray="29.5 9.8" />
                                    <circle class="tl-contact-submit__spinner-dot" cx="8" cy="8" r="3"
                                        fill="currentColor" />
                                </svg>
                            </span>
                            <span data-submit-label>Send message</span>
                        </button>
                    </form>
                </div>

                <aside class="tl-contact-aside" aria-labelledby="contact-details-heading">
                    <div class="tl-contact-aside__intro">
                        <p class="tl-contact-eyebrow">Details</p>
                        <h2 id="contact-details-heading">Also useful</h2>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-envelope class="tl-contact-icon" width="18" height="18" />
                        </span>
                        <div>
                            <h3>Email</h3>
                            <a class="tl-contact-email" href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                        </div>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-user-plus class="tl-contact-icon" width="18" height="18" />
                        </span>
                        <div>
                            <h3>Account access</h3>
                            <p>Therapist accounts are created through approved onboarding — no public signup.</p>
                        </div>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-clock class="tl-contact-icon" width="18" height="18" />
                        </span>
                        <div>
                            <h3>Response time</h3>
                            <p>We aim to reply within two business days.</p>
                        </div>
                    </div>
                </aside>
                </div>
            </div>
        </section>
    </main>

    @include('partials.public-footer')
</body>
</html>
