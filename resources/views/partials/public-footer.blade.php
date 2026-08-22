@php
    use App\Support\Localization\PublicTranslator;
@endphp

<footer class="tl-footer" aria-label="{{ __('public/footer.site_footer_aria_label') }}">
    <div class="tl-footer__inner">
        <div class="tl-footer__top">
            <div class="tl-footer__brand">
                <a class="tl-footer__brand-name" href="{{ route('public.home', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.brand_name') }}</a>
                <p class="tl-footer__tagline">{{ __('public/footer.tagline') }}</p>
            </div>

            <nav class="tl-footer__nav" aria-label="{{ __('public/footer.nav_aria_label') }}">
                <a href="{{ route('public.home', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.home') }}</a>
                <a href="{{ route('about', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.about') }}</a>
                <a href="{{ route('policies', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.policies') }}</a>
                <a href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}">{{ __('public/footer.contact') }}</a>
                <a href="{{ url('/login') }}">{{ __('public/footer.sign_in') }}</a>
            </nav>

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

        <div class="tl-footer__bottom">
            <p class="tl-footer__copy">{{ PublicTranslator::trans('public/footer.copyright', ['year' => (int) date('Y')]) }}</p>
        </div>
    </div>
</footer>
