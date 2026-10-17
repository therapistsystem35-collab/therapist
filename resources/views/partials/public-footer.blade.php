@php
    use App\Support\Localization\PublicTranslator;
@endphp

<footer class="tl-footer" aria-label="{{ __('public/footer.site_footer_aria_label') }}">
    <div class="tl-footer__inner">
        <div class="tl-footer__top">
            <div class="tl-footer__brand">
                <a class="tl-footer__logo-link" href="{{ route('public.home', ['locale' => $locale ?? 'en']) }}">
                    <img
                        class="tl-footer__logo"
                        src="{{ asset('Images/Logo-dashboards.svg') }}"
                        alt="{{ __('public/nav.logo_alt') }}"
                        width="1400"
                        height="371"
                        decoding="async"
                    >
                </a>
                <p class="tl-footer__tagline">{{ __('public/footer.tagline') }}</p>
            </div>

            <nav class="tl-footer__nav" aria-label="{{ __('public/footer.nav_aria_label') }}">
                <p class="tl-footer__label">{{ __('public/footer.explore_label') }}</p>
                <a href="{{ route('public.home', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.home') }}</a>
                <a href="{{ route('about', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.about') }}</a>
                @if (config('blog.arabic_enabled') || ($locale ?? 'en') !== 'ar')
                    <a href="{{ route('blog.index', ['locale' => $locale ?? 'en']) }}" @if (request()->routeIs('blog.*')) aria-current="page" @endif>{{ __('public/footer.blog') }}</a>
                @endif
                <a href="{{ route('policies', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.policies') }}</a>
                <a href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.contact') }}</a>
                <a href="{{ url('/login') }}">{{ __('public/footer.sign_in') }}</a>
            </nav>

            <div class="tl-footer__reach">
                <p class="tl-footer__label">{{ __('public/footer.reach_label') }}</p>
                <ul class="tl-footer__contact">
                    <li>
                        <a href="tel:{{ config('contact.phone_e164') }}"><span dir="ltr">{{ config('contact.phone_display') }}</span></a>
                    </li>
                    <li>
                        <a href="mailto:{{ config('contact.to_email') }}"><span dir="ltr">{{ config('contact.to_email') }}</span></a>
                    </li>
                    <li>
                        <a
                            href="{{ config('contact.instagram_url') }}"
                            target="_blank"
                            rel="noopener noreferrer"
                        >{{ __('public/footer.instagram') }}</a>
                    </li>
                </ul>
            </div>
        </div>

        <div class="tl-footer__bottom">
            <p class="tl-footer__copy">{{ PublicTranslator::trans('public/footer.copyright', ['year' => (int) date('Y')]) }}</p>
        </div>
    </div>
</footer>
