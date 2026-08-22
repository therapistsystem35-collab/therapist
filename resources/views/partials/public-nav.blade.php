<a class="tl-skip-link" href="#main-content">Skip to content</a>

<header class="tl-nav" data-public-nav>
    <a class="tl-nav__logo" href="{{ url('/home') }}">
        <span class="tl-nav__logo-crop">
            <img class="tl-nav__logo-img" src="{{ asset('Images/Logo-dashboards.webp') }}" alt="TheraLink" decoding="async">
        </span>
    </a>

    <nav class="tl-nav__links tl-nav__links--desktop" aria-label="Primary navigation">
        <a href="{{ url('/home') }}" @if (request()->is('home')) aria-current="page" @endif>Home</a>
        <a href="{{ url('/about') }}" @if (request()->is('about')) aria-current="page" @endif>About Us</a>
        <a href="{{ url('/policies') }}" @if (request()->is('policies')) aria-current="page" @endif>Policies</a>
        <a href="{{ url('/contact') }}" @if (request()->is('contact')) aria-current="page" @endif>Contact Us</a>
    </nav>

    <a
        href="{{ url('/login') }}"
        class="tl-btn tl-btn--nav tl-nav__signin"
        @if (request()->is('login')) aria-current="page" @endif
    >Sign in</a>

    <button
        type="button"
        class="tl-nav__menu-button"
        aria-label="Open navigation"
        aria-expanded="false"
        aria-controls="tl-public-mobile-menu"
        data-nav-toggle
    >
        <span class="tl-nav__menu-icon" aria-hidden="true">
            <span></span>
            <span></span>
            <span></span>
        </span>
    </button>

    <nav
        id="tl-public-mobile-menu"
        class="tl-nav__mobile-menu"
        aria-label="Mobile navigation"
        data-nav-menu
        hidden
    >
        <a href="{{ url('/home') }}" @if (request()->is('home')) aria-current="page" @endif>Home</a>
        <a href="{{ url('/about') }}" @if (request()->is('about')) aria-current="page" @endif>About Us</a>
        <a href="{{ url('/policies') }}" @if (request()->is('policies')) aria-current="page" @endif>Policies</a>
        <a href="{{ url('/contact') }}" @if (request()->is('contact')) aria-current="page" @endif>Contact Us</a>
        <a href="{{ url('/login') }}" class="tl-btn tl-btn--nav" @if (request()->is('login')) aria-current="page" @endif>Sign in</a>
    </nav>
</header>

<noscript>
    <style nonce="{{ $cspNonce }}">
        @media (max-width: 1080px) {
            .tl-nav {
                position: relative;
                flex-wrap: wrap;
            }

            .tl-nav .tl-nav__links--desktop,
            .tl-nav .tl-nav__signin {
                display: none;
            }

            .tl-nav .tl-nav__mobile-menu[hidden] {
                position: relative;
                inset: auto;
                display: grid !important;
                flex: 0 0 100%;
                max-height: none;
            }
        }
    </style>
</noscript>

<script src="{{ asset('js/filament/public/public-nav.js') }}" nonce="{{ $cspNonce }}"></script>
