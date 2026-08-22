<footer class="tl-footer" aria-label="Site footer">
    <div class="tl-footer__inner">
        <div class="tl-footer__top">
            <div class="tl-footer__brand">
                <a class="tl-footer__brand-name" href="{{ url('/home') }}">TheraLink</a>
                <p class="tl-footer__tagline">Practice management for therapists and clinics.</p>
            </div>

            <nav class="tl-footer__nav" aria-label="Footer">
                <a href="{{ url('/home') }}">Home</a>
                <a href="{{ url('/about') }}">About Us</a>
                <a href="{{ url('/policies') }}">Policies</a>
                <a href="{{ url('/contact') }}">Contact Us</a>
                <a href="{{ url('/login') }}">Sign in</a>
            </nav>

            <ul class="tl-footer__contact">
                <li>
                    <a href="tel:{{ config('contact.phone_e164') }}">{{ config('contact.phone_display') }}</a>
                </li>
                <li>
                    <a href="mailto:{{ config('contact.to_email') }}">{{ config('contact.to_email') }}</a>
                </li>
                <li>
                    <a
                        href="{{ config('contact.instagram_url') }}"
                        target="_blank"
                        rel="noopener noreferrer"
                    >Instagram</a>
                </li>
            </ul>
        </div>

        <div class="tl-footer__bottom">
            <p class="tl-footer__copy">&copy; {{ date('Y') }} TheraLink. All rights reserved.</p>
        </div>
    </div>
</footer>
