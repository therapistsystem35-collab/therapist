<!DOCTYPE html>
<html lang="{{ __('public/contact.html_lang') }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A1F2E">
    <title>{{ __('public/contact.meta_title') }}</title>
    @include('partials.favicon')
    <meta name="description" content="{{ __('public/contact.meta_description') }}">
    @php
        $publicContactUrl = url('/'.($locale ?? 'en').'/contact');
        $ogLocale = ($locale ?? 'en') === 'ar' ? 'ar_SA' : 'en_US';
    @endphp
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ __('public/contact.og_title') }}">
    <meta property="og:description" content="{{ __('public/contact.og_description') }}">
    <meta property="og:url" content="{{ $publicContactUrl }}">
    <meta property="og:locale" content="{{ $ogLocale }}">
    <meta property="og:locale:alternate" content="{{ ($locale ?? 'en') === 'ar' ? 'en_US' : 'ar_SA' }}">
    <meta property="og:site_name" content="{{ config('app.name', 'TheraLink') }}">
    <meta property="og:image" content="{{ asset('Images/homepage.webp') }}">
    <meta property="og:image:width" content="1672">
    <meta property="og:image:height" content="941">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ __('public/contact.twitter_title') }}">
    <meta name="twitter:description" content="{{ __('public/contact.twitter_description') }}">
    <meta name="twitter:image" content="{{ asset('Images/homepage.webp') }}">
    <link rel="canonical" href="{{ $publicContactUrl }}">
    <link rel="alternate" hreflang="en" href="{{ url('/en/contact') }}">
    <link rel="alternate" hreflang="ar" href="{{ url('/ar/contact') }}">
    <link rel="alternate" hreflang="x-default" href="{{ url('/en/contact') }}">
    <script type="application/ld+json" nonce="{{ $cspNonce }}">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": "TheraLink",
        "url": @json(rtrim((string) config('app.url'), '/')),
        "logo": @json(asset('Images/Logo-dashboards.webp')),
        {{-- add verified social/profile URLs here --}}
        "sameAs": []
    }
    </script>
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}?v={{ filemtime(public_path('css/filament/public/home.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/contact.css') }}?v={{ filemtime(public_path('css/filament/public/contact.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/public/contact-phone-picker.css') }}?v={{ filemtime(public_path('css/public/contact-phone-picker.css')) }}">
</head>
<body class="tl-contact-page">
    @include('partials.public-nav')

    @php
        use App\Support\Localization\PublicTranslator;

        $values = $formValues ?? [];
        $visibleContactError = session('contact_error') ?? ($contactError ?? null);
    @endphp

    <main id="main-content" class="tl-main tl-contact-main" tabindex="-1">
        <section class="tl-contact-section" aria-labelledby="contact-form-heading">
            <div class="tl-contact-container">
                <header class="tl-contact-header">
                    <p class="tl-contact-eyebrow">{{ __('public/contact.eyebrow') }}</p>
                    <h1 id="contact-form-heading" class="tl-contact-page-title">{{ __('public/contact.page_title') }}</h1>
                    <p class="tl-contact-header__lead">{{ __('public/contact.header_lead') }}</p>
                </header>

                <div class="tl-contact-grid">
                <div class="tl-contact-panel">
                    @if (session('contact_success'))
                        <div class="tl-contact-alert tl-contact-alert--success" role="status" aria-live="polite" tabindex="-1" data-contact-feedback>
                            <x-heroicon-o-check-circle class="tl-contact-icon" width="20" height="20" aria-hidden="true" />
                            <p>{!! session('contact_success') !!}</p>
                        </div>
                    @endif

                    @if ($visibleContactError)
                        <div class="tl-contact-alert tl-contact-alert--error" role="alert" aria-live="assertive" tabindex="-1" data-contact-feedback>
                            <x-heroicon-o-exclamation-triangle class="tl-contact-icon" width="20" height="20" aria-hidden="true" />
                            <p>
                                {{ $visibleContactError }}
                                <a href="mailto:{{ $contactEmail }}">{{ __('public/contact.error_email_prefix') }} <span dir="ltr">{{ $contactEmail }}</span></a>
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
                                <h3 id="contact-validation-heading">{{ __('public/contact.validation_summary_heading') }}</h3>
                                <ul>
                                    @foreach ($errors->keys() as $field)
                                        @php
                                            $fieldLabels = [
                                                'name' => __('public/contact.name_label'),
                                                'email' => __('public/contact.email_label'),
                                                'phone' => __('public/contact.phone_label'),
                                                'enquiry_type' => __('public/contact.enquiry_type_label'),
                                                'subject' => __('public/contact.subject_label'),
                                                'message' => __('public/contact.message_label'),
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

                    <form method="POST" action="{{ route('contact.store', ['locale' => $locale]) }}" class="tl-contact-form" data-contact-form novalidate>
                        @csrf
                        <input type="hidden" name="_contact_token" value="{{ $formToken }}">

                        <div class="tl-contact-honeypot" aria-hidden="true">
                            <label for="contact-website">{{ __('public/contact.honeypot_label') }}</label>
                            <input id="contact-website" type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true">
                        </div>

                        <div class="tl-contact-field-row">
                            <div class="tl-contact-field">
                                <label for="contact-name">{{ __('public/contact.name_label') }} <span aria-hidden="true">*</span></label>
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
                                <label for="contact-email">{{ __('public/contact.email_label') }} <span aria-hidden="true">*</span></label>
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
                                <label for="contact-phone">{{ __('public/contact.phone_label') }} <span class="tl-contact-optional">{{ __('public/contact.optional_label') }}</span></label>
                                <x-phone-country-input-static
                                    id="contact-phone"
                                    name="phone"
                                    :value="old('phone', $values['phone'] ?? '')"
                                    class=""
                                    describedby="{{ $errors->has('phone') ? 'contact-phone-error' : null }}"
                                    :invalid="$errors->has('phone')"
                                />
                                <p
                                    id="contact-phone-error"
                                    class="tl-contact-field__feedback"
                                    data-field-feedback="phone"
                                    aria-live="polite"
                                >{{ $errors->first('phone') }}</p>
                            </div>

                            <div class="tl-contact-field">
                                <label for="contact-enquiry-type">{{ __('public/contact.enquiry_type_label') }} <span aria-hidden="true">*</span></label>
                                <select
                                    id="contact-enquiry-type"
                                    name="enquiry_type"
                                    required
                                    aria-required="true"
                                    @if ($errors->has('enquiry_type')) aria-describedby="contact-enquiry-type-error" @endif
                                    @error('enquiry_type') aria-invalid="true" @enderror
                                >
                                    <option value="">{{ __('public/contact.enquiry_type_placeholder') }}</option>
                                    @foreach ($enquiryTypes as $value => $label)
                                        <option value="{{ $value }}" @selected(old('enquiry_type', $values['enquiry_type'] ?? '') === $value)>{{ __('public/contact.enquiry_type_' . $value) }}</option>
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
                            <label for="contact-subject">{{ __('public/contact.subject_label') }} <span aria-hidden="true">*</span></label>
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
                            <label for="contact-message">{{ __('public/contact.message_label') }} <span aria-hidden="true">*</span></label>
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
                            {{ __('public/contact.privacy_note') }}
                            <a href="{{ route('policies', ['locale' => $locale]) }}#privacy">{{ __('public/contact.privacy_link') }}</a>
                        </p>

                        <button type="submit" class="tl-btn tl-btn--primary tl-contact-submit" data-contact-submit>
                            <span class="tl-contact-submit__loader" data-submit-loader hidden>
                                <x-heartbeat-loader size="md" variant="on-primary" />
                            </span>
                            <span data-submit-label>{{ __('public/contact.submit_label') }}</span>
                        </button>
                    </form>
                </div>

                <aside class="tl-contact-aside" aria-labelledby="contact-details-heading">
                    <div class="tl-contact-aside__intro">
                        <p class="tl-contact-eyebrow">{{ __('public/contact.aside_eyebrow') }}</p>
                        <h2 id="contact-details-heading">{{ __('public/contact.aside_heading') }}</h2>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-envelope class="tl-contact-icon" width="18" height="18" />
                        </span>
                        <div>
                            <h3>{{ __('public/contact.aside_email_title') }}</h3>
                            <a class="tl-contact-email" href="mailto:{{ $contactEmail }}"><span dir="ltr">{{ $contactEmail }}</span></a>
                        </div>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-user-plus class="tl-contact-icon" width="18" height="18" />
                        </span>
                        <div>
                            <h3>{{ __('public/contact.aside_access_title') }}</h3>
                            <p>{{ __('public/contact.aside_access_copy') }}</p>
                        </div>
                    </div>

                    <div class="tl-contact-info-block">
                        <span class="tl-contact-info-block__icon" aria-hidden="true">
                            <x-heroicon-o-clock class="tl-contact-icon" width="18" height="18" />
                        </span>
                        <div>
                            <h3>{{ __('public/contact.aside_response_title') }}</h3>
                            <p>{{ __('public/contact.aside_response_copy') }}</p>
                        </div>
                    </div>
                </aside>
                </div>
            </div>
        </section>
    </main>

    @include('partials.public-footer')

    @include('partials.public-i18n-script', [
        'extraI18n' => [
            'nameMin' => PublicTranslator::trans('public/contact.js.name_min'),
            'emailRequired' => PublicTranslator::trans('public/contact.js.email_required'),
            'emailInvalid' => PublicTranslator::trans('public/contact.js.email_invalid'),
            'phoneMin' => PublicTranslator::trans('public/contact.js.phone_min'),
            'enquiryTypeRequired' => PublicTranslator::trans('public/contact.js.enquiry_type_required'),
            'subjectMin' => PublicTranslator::trans('public/contact.js.subject_min'),
            'messageMin' => PublicTranslator::trans('public/contact.js.message_min'),
            'fieldValid' => PublicTranslator::trans('public/contact.js.field_valid'),
            'submitLabel' => PublicTranslator::trans('public/contact.submit_label'),
            'submitting' => PublicTranslator::trans('public/contact.submitting'),
        ],
        'includeFlagSelect' => true,
    ])
    <script src="{{ asset('js/filament/public/contact.js') }}?v={{ filemtime(public_path('js/filament/public/contact.js')) }}" defer></script>
</body>
</html>
