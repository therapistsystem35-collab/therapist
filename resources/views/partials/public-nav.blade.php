@php
    use App\Support\Localization\PublicLocale;

    $currentLocale = $locale ?? PublicLocale::DEFAULT;
    $currentRoute = request()->route();
    $showBlogLink = config('blog.arabic_enabled') || $currentLocale !== 'ar';
    $namedPublicRoutes = ['public.home', 'about', 'policies', 'contact.show'];
    $query = request()->getQueryString();

    $buildLocaleUrl = static function (string $targetLocale) use ($currentRoute, $namedPublicRoutes, $query): string {
        if ($currentRoute?->getName() !== null && in_array($currentRoute->getName(), $namedPublicRoutes, true)) {
            $routeParameters = $currentRoute->parameters();
            $routeParameters['locale'] = $targetLocale;
            $url = route($currentRoute->getName(), $routeParameters);
        } else {
            $url = route('public.home', ['locale' => $targetLocale]);
        }

        if ($query) {
            $url .= '?'.$query;
        }

        return $url;
    };

    $localeUrls = $publicLocaleUrls ?? [];
    foreach (PublicLocale::SUPPORTED as $supportedLocale) {
        $localeUrls[$supportedLocale] ??= $buildLocaleUrl($supportedLocale);
    }
@endphp

<a class="tl-skip-link" href="#main-content">{{ __('public/nav.skip_to_content') }}</a>

<header class="tl-nav" data-public-nav>
    <a class="tl-nav__logo" href="{{ route('public.home', ['locale' => $currentLocale]) }}">
        <span class="tl-nav__logo-crop">
            <img class="tl-nav__logo-img" src="{{ asset('Images/Logo-dashboards.webp') }}" alt="{{ __('public/nav.logo_alt') }}" decoding="async">
        </span>
    </a>

    <nav class="tl-nav__links tl-nav__links--desktop" aria-label="{{ __('public/nav.primary_aria_label') }}">
        <a href="{{ route('public.home', ['locale' => $currentLocale]) }}" @if (request()->routeIs('public.home')) aria-current="page" @endif>{{ __('public/nav.home') }}</a>
        <a href="{{ route('about', ['locale' => $currentLocale]) }}" @if (request()->routeIs('about')) aria-current="page" @endif>{{ __('public/nav.about') }}</a>
        @if ($showBlogLink)
            <a href="{{ route('blog.index', ['locale' => $currentLocale]) }}" @if (request()->routeIs('blog.*')) aria-current="page" @endif>{{ __('public/nav.blog') }}</a>
        @endif
        <a href="{{ route('policies', ['locale' => $currentLocale]) }}" @if (request()->routeIs('policies')) aria-current="page" @endif>{{ __('public/nav.policies') }}</a>
        <a href="{{ route('contact.show', ['locale' => $currentLocale]) }}" @if (request()->routeIs('contact.show')) aria-current="page" @endif>{{ __('public/nav.contact') }}</a>
    </nav>

    <div class="tl-nav__actions">
        @include('partials.public-locale-switcher', [
            'currentLocale' => $currentLocale,
            'localeUrls' => $localeUrls,
            'menuId' => 'tl-nav-locale-menu-desktop',
            'variant' => 'bar',
        ])

        <a
            href="{{ url('/login') }}"
            class="tl-btn tl-btn--nav tl-nav__signin"
            @if (request()->is('login')) aria-current="page" @endif
        >{{ __('public/nav.sign_in') }}</a>
    </div>

    <button
        type="button"
        class="tl-nav__menu-button"
        aria-label="{{ __('public/nav.open_navigation') }}"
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
        aria-label="{{ __('public/nav.mobile_aria_label') }}"
        data-nav-menu
        hidden
    >
        <a href="{{ route('public.home', ['locale' => $currentLocale]) }}" @if (request()->routeIs('public.home')) aria-current="page" @endif>{{ __('public/nav.home') }}</a>
        <a href="{{ route('about', ['locale' => $currentLocale]) }}" @if (request()->routeIs('about')) aria-current="page" @endif>{{ __('public/nav.about') }}</a>
        @if ($showBlogLink)
            <a href="{{ route('blog.index', ['locale' => $currentLocale]) }}" @if (request()->routeIs('blog.*')) aria-current="page" @endif>{{ __('public/nav.blog') }}</a>
        @endif
        <a href="{{ route('policies', ['locale' => $currentLocale]) }}" @if (request()->routeIs('policies')) aria-current="page" @endif>{{ __('public/nav.policies') }}</a>
        <a href="{{ route('contact.show', ['locale' => $currentLocale]) }}" @if (request()->routeIs('contact.show')) aria-current="page" @endif>{{ __('public/nav.contact') }}</a>

        <div class="tl-nav__mobile-locale">
            @include('partials.public-locale-switcher', [
                'currentLocale' => $currentLocale,
                'localeUrls' => $localeUrls,
                'menuId' => 'tl-nav-locale-menu-mobile',
                'variant' => 'drawer',
            ])
        </div>

        <a href="{{ url('/login') }}" class="tl-btn tl-btn--nav" @if (request()->is('login')) aria-current="page" @endif>{{ __('public/nav.sign_in') }}</a>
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
            .tl-nav .tl-nav__actions {
                display: none;
            }

            .tl-nav .tl-nav__mobile-menu[hidden] {
                position: relative;
                inset: auto;
                display: grid !important;
                flex: 0 0 100%;
                max-height: none;
            }

            .tl-nav__mobile-menu .tl-nav__locale-menu {
                position: static;
                display: grid !important;
                margin-top: 0.35rem;
                box-shadow: none;
                border: 1px solid color-mix(in srgb, var(--tl-blue) 18%, transparent);
            }
        }
    </style>
</noscript>

<script src="{{ asset('js/filament/public/public-nav.js') }}?v={{ filemtime(public_path('js/filament/public/public-nav.js')) }}" nonce="{{ $cspNonce }}"></script>
