<!DOCTYPE html>
<html lang="{{ __('marketing.policies.html_lang') }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('public.partials.site-verification')
    <meta name="theme-color" content="#0A1F2E">
    <title>{{ __('marketing.policies.meta_title') }}</title>
    <meta
        name="description"
        content="{{ __('marketing.policies.meta_description') }}"
    >
    @php
        $publicPoliciesUrl = url('/'.($locale ?? 'en').'/policies');
        $ogLocale = ($locale ?? 'en') === 'ar' ? 'ar_SA' : 'en_US';
    @endphp
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ __('marketing.policies.og_title') }}">
    <meta
        property="og:description"
        content="{{ __('marketing.policies.og_description') }}"
    >
    <meta property="og:url" content="{{ $publicPoliciesUrl }}">
    <meta property="og:locale" content="{{ $ogLocale }}">
    <meta property="og:locale:alternate" content="{{ ($locale ?? 'en') === 'ar' ? 'en_US' : 'ar_SA' }}">
    <meta property="og:site_name" content="{{ config('app.name', 'TheraLink') }}">
    <meta property="og:image" content="{{ asset('Images/homepage.webp') }}">
    <meta property="og:image:width" content="1672">
    <meta property="og:image:height" content="941">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ __('marketing.policies.twitter_title') }}">
    <meta name="twitter:description" content="{{ __('marketing.policies.twitter_description') }}">
    <meta name="twitter:image" content="{{ asset('Images/homepage.webp') }}">
    <link rel="canonical" href="{{ $publicPoliciesUrl }}">
    <link rel="alternate" hreflang="en" href="{{ url('/en/policies') }}">
    <link rel="alternate" hreflang="ar" href="{{ url('/ar/policies') }}">
    <link rel="alternate" hreflang="x-default" href="{{ url('/en/policies') }}">
    @include('public.partials.organization-json-ld')
    @include('partials.favicon')
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/site/home.css') }}?v={{ filemtime(public_path('css/site/home.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/site/policies.css') }}?v={{ filemtime(public_path('css/site/policies.css')) }}">
</head>
<body class="tl-policies-page">
    @include('partials.public-nav')

    <main id="main-content" class="tl-main tl-policies-main" tabindex="-1">
        <h1 id="policies-title" class="tl-visually-hidden">{{ __('marketing.policies.page_title') }}</h1>

{{-- At a glance — scannable policy summary --}}
        <section class="tl-policies-band tl-policies-band--glance" aria-labelledby="policy-glance-title">
            <div class="tl-policies-container">
                <div class="tl-policy-glance__heading">
                    <p class="tl-policies-eyebrow">{{ __('marketing.policies.glance_eyebrow') }}</p>
                    <h2 id="policy-glance-title">{{ __('marketing.policies.glance_heading') }}</h2>
                    <p class="tl-policies-updated">
                        <span>{{ __('marketing.policies.last_updated_label') }}:</span>
                        <time datetime="{{ __('marketing.policies.last_updated_date') }}">{{ __('marketing.policies.last_updated_date') }}</time>
                    </p>
                    <p class="tl-policy-glance__lead">
                        {!! __('marketing.policies.glance_lead') !!}
                    </p>
                </div>

                <div class="tl-policy-glance__grid">
                    <article class="tl-policy-glance-card">
                        <div class="tl-policy-icon-badge" aria-hidden="true">
                            <x-heroicon-o-circle-stack class="tl-policies-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.policies.glance_1_title') }}</h3>
                        <p>{{ __('marketing.policies.glance_1_copy') }}</p>
                    </article>
                    <article class="tl-policy-glance-card">
                        <div class="tl-policy-icon-badge tl-policy-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-lock-closed class="tl-policies-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.policies.glance_2_title') }}</h3>
                        <p>{{ __('marketing.policies.glance_2_copy') }}</p>
                    </article>
                    <article class="tl-policy-glance-card">
                        <div class="tl-policy-icon-badge" aria-hidden="true">
                            <x-heroicon-o-building-office-2 class="tl-policies-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.policies.glance_3_title') }}</h3>
                        <p>{!! __('marketing.policies.glance_3_copy') !!}</p>
                    </article>
                    <article class="tl-policy-glance-card">
                        <div class="tl-policy-icon-badge tl-policy-icon-badge--green" aria-hidden="true">
                            <x-heroicon-o-envelope class="tl-policies-icon" width="20" height="20" />
                        </div>
                        <h3>{{ __('marketing.policies.glance_4_title') }}</h3>
                        <p>
                            @if ($locale === 'ar')
                                {!! __('marketing.policies.glance_4_copy') !!}
                            @else
                                {!! __('marketing.policies.glance_4_copy', [
                                    'email' => '<a href="mailto:'.e(config('contact.to_email')).'"><span dir="ltr">'.e(config('contact.to_email')).'</span></a>',
                                    'link' => '<a href="'.e(route('contact.show', ['locale' => $locale])).'">'.e(__('marketing.policies.glance_4_contact_form_link')).'</a>',
                                ]) !!}
                            @endif
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <section class="tl-policies-band tl-policies-band--legal" aria-labelledby="security-privacy-title">
            <div class="tl-policies-container">
                <div class="tl-policy-glance__heading tl-policy-glance__heading--legal">
                    <p class="tl-policies-eyebrow">{{ __('marketing.policies.security_eyebrow') }}</p>
                    <h2 id="security-privacy-title">{{ __('marketing.policies.security_heading') }}</h2>
                    <p class="tl-policy-glance__lead tl-policy-glance__lead--legal">
                        {{ __('marketing.policies.security_lead') }}
                    </p>
                </div>

                <section id="security-and-privacy" class="tl-legal-section tl-legal-section--major tl-legal-section--flush" aria-labelledby="security-privacy-title">
                    <div class="tl-policy-section-heading">
                        <h3>{{ __('marketing.policies.protection_heading') }}</h3>
                    </div>
                    <div class="tl-protection-list" aria-label="{{ __('marketing.policies.protection_list_aria_label') }}">
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon" aria-hidden="true">
                                <x-heroicon-o-squares-2x2 class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>{{ __('marketing.policies.protection_1_title') }}</h4>
                                <p>{{ __('marketing.policies.protection_1_copy') }}</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon tl-protection-item__icon--green" aria-hidden="true">
                                <x-heroicon-o-lock-closed class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>{{ __('marketing.policies.protection_2_title') }}</h4>
                                <p>{{ __('marketing.policies.protection_2_copy') }}</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon" aria-hidden="true">
                                <x-heroicon-o-clipboard-document-check class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>{{ __('marketing.policies.protection_3_title') }}</h4>
                                <p>{{ __('marketing.policies.protection_3_copy') }}</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon tl-protection-item__icon--green" aria-hidden="true">
                                <x-heroicon-o-folder class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>{{ __('marketing.policies.protection_4_title') }}</h4>
                                <p>{{ __('marketing.policies.protection_4_copy') }}</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon" aria-hidden="true">
                                <x-heroicon-o-user-circle class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>{{ __('marketing.policies.protection_5_title') }}</h4>
                                <p>{{ __('marketing.policies.protection_5_copy') }}</p>
                            </div>
                        </article>
                        <article class="tl-protection-item">
                            <div class="tl-protection-item__icon tl-protection-item__icon--green" aria-hidden="true">
                                <x-heroicon-o-arrow-down-tray class="tl-policies-icon" width="20" height="20" />
                            </div>
                            <div class="tl-protection-item__copy">
                                <h4>{{ __('marketing.policies.protection_6_title') }}</h4>
                                <p>{{ __('marketing.policies.protection_6_copy') }}</p>
                            </div>
                        </article>
                    </div>

                    <div class="tl-policy-section-heading">
                        <h3>{{ __('marketing.policies.scenarios_heading') }}</h3>
                    </div>
                    <script type="application/ld+json" nonce="{{ $cspNonce }}">
                    {
                        "@@context": "https://schema.org",
                        "@@type": "FAQPage",
                        "mainEntity": [
                            {
                                "@@type": "Question",
                                "name": @json(__('marketing.policies.faq_1_question')),
                                "acceptedAnswer": {
                                    "@@type": "Answer",
                                    "text": @json(strip_tags(__('marketing.policies.faq_1_answer')))
                                }
                            },
                            {
                                "@@type": "Question",
                                "name": @json(__('marketing.policies.faq_2_question')),
                                "acceptedAnswer": {
                                    "@@type": "Answer",
                                    "text": @json(__('marketing.policies.faq_2_answer'))
                                }
                            },
                            {
                                "@@type": "Question",
                                "name": @json(__('marketing.policies.faq_3_question')),
                                "acceptedAnswer": {
                                    "@@type": "Answer",
                                    "text": @json(__('marketing.policies.faq_3_answer'))
                                }
                            },
                            {
                                "@@type": "Question",
                                "name": @json(__('marketing.policies.faq_4_question')),
                                "acceptedAnswer": {
                                    "@@type": "Answer",
                                    "text": @json(__('marketing.policies.faq_4_answer'))
                                }
                            }
                        ]
                    }
                    </script>
                    <div class="tl-scenario-accordion" aria-label="{{ __('marketing.policies.scenarios_aria_label') }}">
                        <details class="tl-scenario-disclosure">
                            <summary>{{ __('marketing.policies.faq_1_question') }}</summary>
                            <p>{!! __('marketing.policies.faq_1_answer') !!}</p>
                        </details>
                        <details class="tl-scenario-disclosure">
                            <summary>{{ __('marketing.policies.faq_2_question') }}</summary>
                            <p>{{ __('marketing.policies.faq_2_answer') }}</p>
                        </details>
                        <details class="tl-scenario-disclosure">
                            <summary>{{ __('marketing.policies.faq_3_question') }}</summary>
                            <p>{{ __('marketing.policies.faq_3_answer') }}</p>
                        </details>
                        <details class="tl-scenario-disclosure">
                            <summary>{{ __('marketing.policies.faq_4_question') }}</summary>
                            <p>{{ __('marketing.policies.faq_4_answer') }}</p>
                        </details>
                    </div>

                    <div class="tl-policy-section-heading">
                        <h3>{{ __('marketing.policies.wont_do_heading') }}</h3>
                    </div>
                    <ul class="tl-policy-plain-list tl-policy-checklist">
                        <li>{{ __('marketing.policies.wont_do_1') }}</li>
                        <li>{{ __('marketing.policies.wont_do_2') }}</li>
                        <li>{{ __('marketing.policies.wont_do_3') }}</li>
                        <li>{{ __('marketing.policies.wont_do_4') }}</li>
                    </ul>
                </section>
            </div>
        </section>

        <section class="tl-policies-band tl-policies-band--contact" aria-labelledby="policies-contact-title">
            <div class="tl-policies-container">
                <div class="tl-policies-contact">
                    <div>
                        <p class="tl-policies-eyebrow">{{ __('marketing.policies.contact_eyebrow') }}</p>
                        <h2 id="policies-contact-title">{{ __('marketing.policies.contact_heading') }}</h2>
                        <p>{!! __('marketing.policies.contact_copy') !!}</p>
                    </div>
                    <div class="tl-policies-contact__actions">
                        <a href="{{ route('contact.show', ['locale' => $locale]) }}" class="tl-btn tl-btn--primary">{{ __('site.nav.contact') }}</a>
                        <a href="{{ route('public.home', ['locale' => $locale]) }}" class="tl-btn tl-btn--secondary">{{ __('site.nav.back_to_home') }}</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    @include('partials.public-footer')

    @include('partials.public-i18n-script')
</body>
</html>
