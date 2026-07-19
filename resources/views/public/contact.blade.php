<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contact Us | TheraLink</title>
    <meta name="description" content="Get in touch with the TheraLink team. Ask about the product, request access, or share feedback.">
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/contact.css') }}">
</head>
<body>
    @include('partials.public-nav')

    <main id="main-content" class="tl-main tl-main--page">
        <section class="tl-section tl-section--page-hero">
            <div class="tl-section__heading">
                <p class="tl-kicker">Contact us</p>
                <h1>Let’s talk about your practice.</h1>
                <p>Ask a question, request access, or share feedback — we usually reply within one business day.</p>
            </div>
        </section>

        <section class="tl-section tl-section--contact">
            <div class="tl-contact-grid">
                <div class="tl-contact-panel">
                    @if (session('contact_success'))
                        <div class="tl-alert tl-alert--success" role="status" aria-live="polite">
                            <x-heroicon-o-check-circle class="tl-icon" aria-hidden="true" />
                            <div>
                                <strong>Message sent.</strong>
                                <span>Thanks for reaching out — we’ll get back to you soon.</span>
                            </div>
                        </div>
                    @endif

                    @if (session('contact_error'))
                        <div class="tl-alert tl-alert--error" role="alert" aria-live="assertive">
                            <x-heroicon-o-exclamation-triangle class="tl-icon" aria-hidden="true" />
                            <div>
                                <strong>Something went wrong.</strong>
                                <span>{{ session('contact_error') }}</span>
                            </div>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="tl-alert tl-alert--error" role="alert" aria-live="assertive">
                            <x-heroicon-o-exclamation-triangle class="tl-icon" aria-hidden="true" />
                            <div>
                                <strong>Please check the form.</strong>
                                <span>Some fields need your attention below.</span>
                            </div>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('contact.store') }}" class="tl-form" novalidate>
                        @csrf

                        <div class="tl-field">
                            <label for="contact-name">Name</label>
                            <input type="text" id="contact-name" name="name" value="{{ old('name') }}"
                                   maxlength="120" required autocomplete="name"
                                   @error('name') aria-invalid="true" @enderror>
                            @error('name')
                                <p class="tl-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="tl-field-row">
                            <div class="tl-field">
                                <label for="contact-email">Email</label>
                                <input type="email" id="contact-email" name="email" value="{{ old('email') }}"
                                       maxlength="190" required autocomplete="email"
                                       @error('email') aria-invalid="true" @enderror>
                                @error('email')
                                    <p class="tl-field__error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="tl-field">
                                <label for="contact-phone">Phone <span class="tl-field__optional">(optional)</span></label>
                                <input type="tel" id="contact-phone" name="phone" value="{{ old('phone') }}"
                                       maxlength="40" autocomplete="tel"
                                       @error('phone') aria-invalid="true" @enderror>
                                @error('phone')
                                    <p class="tl-field__error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="tl-field">
                            <label for="contact-subject">Subject</label>
                            <input type="text" id="contact-subject" name="subject" value="{{ old('subject') }}"
                                   maxlength="160" required
                                   @error('subject') aria-invalid="true" @enderror>
                            @error('subject')
                                <p class="tl-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="tl-field">
                            <label for="contact-message">Message</label>
                            <textarea id="contact-message" name="message" rows="6" maxlength="4000" required
                                      @error('message') aria-invalid="true" @enderror>{{ old('message') }}</textarea>
                            @error('message')
                                <p class="tl-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <x-turnstile-widget />
                        @error('cf-turnstile-response')
                            <p class="tl-field__error">{{ $message }}</p>
                        @enderror

                        <button type="submit" class="tl-btn tl-btn--primary tl-form__submit">Send message</button>
                    </form>
                </div>

                <aside class="tl-contact-aside" aria-label="Contact details">
                    <h2>Other ways to reach us</h2>
                    <ul class="tl-contact-list">
                        <li>
                            <span class="tl-contact-list__icon" aria-hidden="true">
                                <x-heroicon-o-envelope class="tl-icon" />
                            </span>
                            <div>
                                <p class="tl-contact-list__label">Email</p>
                                <p class="tl-contact-list__value">[Placeholder — confirm address]</p>
                            </div>
                        </li>
                        <li>
                            <span class="tl-contact-list__icon" aria-hidden="true">
                                <x-heroicon-o-phone class="tl-icon" />
                            </span>
                            <div>
                                <p class="tl-contact-list__label">Phone</p>
                                <p class="tl-contact-list__value">[Placeholder — confirm number]</p>
                            </div>
                        </li>
                        <li>
                            <span class="tl-contact-list__icon" aria-hidden="true">
                                <x-heroicon-o-map-pin class="tl-icon" />
                            </span>
                            <div>
                                <p class="tl-contact-list__label">Location</p>
                                <p class="tl-contact-list__value">Lebanon [Placeholder — confirm address]</p>
                            </div>
                        </li>
                    </ul>
                    <p class="tl-contact-note">Contact details above are placeholders pending confirmation.</p>
                </aside>
            </div>
        </section>
    </main>

    @include('partials.public-footer')

    <x-turnstile-scripts />
</body>
</html>
