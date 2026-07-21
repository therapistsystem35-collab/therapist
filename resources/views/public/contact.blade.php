<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#EBF5EE">
    <title>Contact Us | TheraLink</title>
    <meta name="description" content="Contact TheraLink about platform access, plans, account help, product questions, privacy, security, or feedback.">
    <link rel="canonical" href="{{ url('/contact') }}">
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/contact.css') }}">
    <script src="{{ asset('js/filament/public/contact.js') }}" defer></script>
</head>
<body class="tl-contact-page">
    @include('partials.public-nav')

    @php
        $values = $formValues ?? [];
        $visibleContactError = session('contact_error') ?? ($contactError ?? null);
    @endphp

    <main id="main-content" class="tl-main tl-contact-main" tabindex="-1">
        <section class="tl-contact-hero" aria-labelledby="contact-hero-heading">
            <div class="tl-contact-container">
                <p class="tl-contact-eyebrow">CONTACT THERALINK</p>
                <h1 id="contact-hero-heading">Let’s talk about your practice.</h1>
                <p class="tl-contact-hero__copy">Ask about access, plans, or the platform — our team reads every message and aims to reply within two business days.</p>
            </div>
        </section>

        <section class="tl-contact-section" aria-labelledby="contact-form-heading">
            <div class="tl-contact-container tl-contact-grid">
                <div class="tl-contact-panel">
                    <div class="tl-contact-panel__heading">
                        <p class="tl-contact-eyebrow">SEND AN ENQUIRY</p>
                        <h2 id="contact-form-heading">How can we help?</h2>
                        <p>Complete the form below and the TheraLink team will receive your message by email.</p>
                    </div>

                    @if (session('contact_success'))
                        <div class="tl-contact-alert tl-contact-alert--success" role="status" aria-live="polite" tabindex="-1" data-contact-feedback>
                            <x-heroicon-o-check-circle class="tl-contact-icon" width="22" height="22" aria-hidden="true" />
                            <p>{{ session('contact_success') }}</p>
                        </div>
                    @endif

                    @if ($visibleContactError)
                        <div class="tl-contact-alert tl-contact-alert--error" role="alert" aria-live="assertive" tabindex="-1" data-contact-feedback>
                            <x-heroicon-o-exclamation-triangle class="tl-contact-icon" width="22" height="22" aria-hidden="true" />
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
                            <x-heroicon-o-exclamation-triangle class="tl-contact-icon" width="22" height="22" aria-hidden="true" />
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
                                    @error('name') aria-invalid="true" aria-describedby="contact-name-error" @enderror
                                >
                                @error('name')
                                    <p id="contact-name-error" class="tl-contact-field__error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="tl-contact-field">
                                <label for="contact-email">Email address <span aria-hidden="true">*</span></label>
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
                                    @error('email') aria-invalid="true" aria-describedby="contact-email-error" @enderror
                                >
                                @error('email')
                                    <p id="contact-email-error" class="tl-contact-field__error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="tl-contact-field-row">
                            <div class="tl-contact-field">
                                <label for="contact-phone">Phone number <span class="tl-contact-optional">Optional</span></label>
                                <input
                                    id="contact-phone"
                                    type="tel"
                                    name="phone"
                                    value="{{ old('phone', $values['phone'] ?? '') }}"
                                    maxlength="30"
                                    autocomplete="tel"
                                    inputmode="tel"
                                    @error('phone') aria-invalid="true" aria-describedby="contact-phone-error" @enderror
                                >
                                @error('phone')
                                    <p id="contact-phone-error" class="tl-contact-field__error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="tl-contact-field">
                                <label for="contact-enquiry-type">Enquiry type <span aria-hidden="true">*</span></label>
                                <select
                                    id="contact-enquiry-type"
                                    name="enquiry_type"
                                    required
                                    aria-required="true"
                                    @error('enquiry_type') aria-invalid="true" aria-describedby="contact-enquiry-type-error" @enderror
                                >
                                    <option value="">Choose an enquiry type</option>
                                    @foreach ($enquiryTypes as $value => $label)
                                        <option value="{{ $value }}" @selected(old('enquiry_type', $values['enquiry_type'] ?? '') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('enquiry_type')
                                    <p id="contact-enquiry-type-error" class="tl-contact-field__error">{{ $message }}</p>
                                @enderror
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
                                @error('subject') aria-invalid="true" aria-describedby="contact-subject-error" @enderror
                            >
                            @error('subject')
                                <p id="contact-subject-error" class="tl-contact-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="tl-contact-field">
                            <label for="contact-message">Message <span aria-hidden="true">*</span></label>
                            <textarea
                                id="contact-message"
                                name="message"
                                rows="7"
                                minlength="20"
                                maxlength="5000"
                                required
                                aria-required="true"
                                @error('message') aria-invalid="true" aria-describedby="contact-message-error contact-privacy-note" @else aria-describedby="contact-privacy-note" @enderror
                            >{{ old('message', $values['message'] ?? '') }}</textarea>
                            @error('message')
                                <p id="contact-message-error" class="tl-contact-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <p id="contact-privacy-note" class="tl-contact-privacy-note">
                            Please do not include urgent medical information or sensitive clinical records. This form is intended for general enquiries.
                            <a href="{{ url('/policies') }}#privacy">Privacy information</a>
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
                    <div>
                        <p class="tl-contact-eyebrow">CONTACT DETAILS</p>
                        <h2 id="contact-details-heading">Useful information</h2>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-envelope class="tl-contact-icon" width="22" height="22" />
                        </span>
                        <div>
                            <h3>Email</h3>
                            <a class="tl-contact-email" href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                        </div>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-user-plus class="tl-contact-icon" width="22" height="22" />
                        </span>
                        <div>
                            <h3>Account access</h3>
                            <p>Therapist accounts are created through approved onboarding. There is no public account registration.</p>
                        </div>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-shield-exclamation class="tl-contact-icon" width="22" height="22" />
                        </span>
                        <div>
                            <h3>Safety and privacy</h3>
                            <p>Please do not send urgent medical information, passwords, payment information, or sensitive clinical records through this form.</p>
                            <a href="{{ url('/policies') }}#privacy">Privacy information</a>
                        </div>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-clock class="tl-contact-icon" width="22" height="22" />
                        </span>
                        <div>
                            <h3>Response time</h3>
                            <p>We aim to reply within two business days. If your enquiry is urgent and relates to an existing account, email us directly.</p>
                        </div>
                    </div>
                </aside>
            </div>
        </section>
    </main>

    @include('partials.public-footer')
</body>
</html>
