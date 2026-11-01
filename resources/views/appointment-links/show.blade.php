{{-- Behind the map and contact buttons of WhatsApp appointment messages, when there is nothing to
     redirect to. One language at a time, picked in AppointmentLinkController::locale().
     Needs: $target (AppointmentLinkTarget), $purpose ('map' or 'contact'), $locale ('en' or 'ar').

     Self contained (no Vite entry), so it works with nothing built. The language switch is the
     public site's own (partials.public-locale-switcher, public-nav.js, home.css values copied
     below). Its links are relative (?lang=), so the page never repeats its own URL: an expired and
     an unknown code get byte for byte the same page.

     One main button per page (map: Google Maps; contact: WhatsApp, else Call). Call, WhatsApp and
     Copy otherwise sit as icon buttons on the phone and address rows.

     Phone, address and names go in <bdi> (phone forced left to right), so a Latin address or a
     +961 number keeps its order inside the Arabic text. --}}
@php
    $t = fn (string $key): string => __('appointment_links.'.$key, [], $locale);
    $rtl = $locale === 'ar';
    $found = $target->found;
    $isMap = $purpose === 'map';
    $title = ! $found ? $t('gone_title') : $t($isMap ? 'map_title' : 'contact_title');
    $hasDetails = $target->address !== null || $target->phoneDisplay !== null;
    $telNumber = $target->phoneE164 ?? ($target->phoneDisplay !== null ? preg_replace('/[^\d+]/', '', $target->phoneDisplay) : null);
    $telUrl = $telNumber !== null && $telNumber !== '' ? 'tel:'.$telNumber : null;
    $whatsAppUrl = $target->phoneE164 !== null ? 'https://wa.me/'.ltrim($target->phoneE164, '+') : null;
    $mapsUrl = $isMap && $target->address !== null
        ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($target->address)
        : null;
    $canCopy = $found && $target->address !== null;

    // The one main button; whatever it does is not repeated as a row icon.
    $primary = match (true) {
        $mapsUrl !== null => 'maps',
        ! $isMap && $whatsAppUrl !== null => 'whatsapp',
        ! $isMap && $telUrl !== null => 'call',
        default => null,
    };
    $callLabel = $t($isMap ? 'call_clinic' : 'call');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#FFFFFF">
    <title>{{ $title }} · TheraLink</title>
    @include('partials.favicon')
    <link rel="preload" href="{{ asset($rtl ? 'fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2' : 'fonts/manrope/manrope-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <style>
        @font-face {
            font-family: 'Manrope';
            font-style: normal;
            font-weight: 400 700;
            font-display: swap;
            src: url('{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}') format('woff2');
        }
        @font-face {
            font-family: 'IBM Plex Sans Arabic';
            font-style: normal;
            font-weight: 100 700;
            font-display: swap;
            src: url('{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}') format('woff2');
            unicode-range: U+0600-06FF, U+0750-077F, U+08A0-08FF, U+FB50-FDFF, U+FE70-FEFF;
        }

        /* Brand: blue #2080BE, green #4EAE92, navy #0A304F. Text and button fills that must pass AA
           use the deeper blue (#1B6FA6: 5.4:1 with white). WhatsApp green carries navy (6.8:1);
           white on it would be 2:1. The --tl-* names feed the public switcher rules below. */
        :root {
            --al-blue: #2080BE;
            --al-blue-text: #1B6FA6;
            --al-green: #4EAE92;
            --al-navy: #0A304F;
            --al-muted: #4B5D6E;
            --al-surface: #FFFFFF;
            --al-page: #F2F8FB;
            --al-tint: #EAF3F9;
            --al-border: rgba(10, 48, 79, 0.12);
            --al-whatsapp: #25D366;
            --al-shadow: 0 18px 40px rgba(10, 48, 79, 0.10);
            --al-ease-out: cubic-bezier(0.23, 1, 0.32, 1);
            --al-font: 'Manrope', 'Segoe UI', system-ui, sans-serif;
            --al-font-ar: 'IBM Plex Sans Arabic', 'Segoe UI', system-ui, sans-serif;
            --tl-blue: var(--al-blue);
            --tl-blue-dark: var(--al-blue-text);
            --tl-navy: var(--al-navy);
            --tl-text: var(--al-navy);
            --tl-pale-blue: var(--al-tint);
            --tl-font: var(--al-font);
        }
        *, *::before, *::after { box-sizing: border-box; }
        [hidden] { display: none !important; }
        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            min-height: 100dvh;
            margin: 0;
            background: var(--al-page);
            color: var(--al-navy);
            font: 400 1rem/1.6 var(--al-font);
            -webkit-font-smoothing: antialiased;
        }
        :lang(ar) { font-family: var(--al-font-ar); }
        h1, p, ul { margin: 0; }
        svg { flex: none; }
        .al-gutter { padding-inline: max(1rem, env(safe-area-inset-left), env(safe-area-inset-right)); }
        .al-column { width: 100%; max-width: 560px; margin-inline: auto; }
        .al-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

        /* Top bar: logo and the public site's language switch, mirrored in Arabic like the site. */
        .al-bar { position: relative; z-index: 5; background: var(--al-surface); }
        .al-bar__inner { display: flex; min-height: 60px; align-items: center; justify-content: space-between; gap: 0.75rem; }
        .al-rule { height: 3px; background: linear-gradient(90deg, var(--al-blue) 0%, var(--al-green) 100%); }
        [dir='rtl'] .al-rule { background: linear-gradient(270deg, var(--al-blue) 0%, var(--al-green) 100%); }
        /* The public site's logo crop (the image has wide margins). */
        .al-logo { display: flex; align-items: center; width: 6.5rem; height: 2.45rem; overflow: hidden; direction: ltr; }
        .al-logo img { display: block; width: auto; height: 2.3rem; max-width: none; transform: scale(2.1); transform-origin: left center; }

        /* The public site's language switcher (public/css/filament/public/home.css .tl-nav__locale*),
           same values. Only the tap areas grow to 44px: the pill through an invisible margin, the
           options through their height. */
        .tl-nav__locale { position: relative; flex-shrink: 0; }
        .tl-nav__locale.is-open { z-index: 5; }
        .tl-nav__locale-trigger {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            min-height: 2.25rem;
            padding: 0.35rem 0.7rem 0.35rem 0.65rem;
            border: 1px solid color-mix(in srgb, var(--tl-blue) 24%, transparent);
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.88);
            color: var(--tl-navy);
            font: 700 0.72rem/1 var(--tl-font);
            letter-spacing: 0.06em;
            text-transform: uppercase;
            cursor: pointer;
            transition: border-color 160ms ease, background-color 160ms ease, box-shadow 160ms ease;
        }
        .tl-nav__locale-trigger::before { content: ''; position: absolute; inset: -5px -4px; }
        .tl-nav__locale-trigger:hover,
        .tl-nav__locale-trigger:focus-visible {
            border-color: color-mix(in srgb, var(--tl-blue) 42%, transparent);
            background: #fff;
            box-shadow: 0 8px 18px rgba(31, 42, 55, 0.08);
            outline: none;
        }
        .tl-nav__locale-trigger:focus-visible { outline: 3px solid rgba(32, 128, 190, 0.5); outline-offset: 2px; }
        .tl-nav__locale-trigger[aria-expanded='true'] {
            border-color: color-mix(in srgb, var(--tl-blue) 48%, transparent);
            background: #fff;
            box-shadow: 0 10px 24px rgba(31, 42, 55, 0.1);
        }
        .tl-nav__locale-trigger-icon { width: 1rem; height: 1rem; color: color-mix(in srgb, var(--tl-blue) 78%, var(--tl-navy)); flex-shrink: 0; }
        .tl-nav__locale-trigger-code { min-width: 1.35rem; text-align: center; }
        .tl-nav__locale-trigger-chevron { width: 0.85rem; height: 0.85rem; color: color-mix(in srgb, var(--tl-navy) 58%, transparent); flex-shrink: 0; transition: transform 180ms ease; }
        .tl-nav__locale-trigger[aria-expanded='true'] .tl-nav__locale-trigger-chevron { transform: rotate(180deg); }
        .tl-nav__locale-menu {
            position: absolute;
            top: calc(100% + 0.45rem);
            inset-inline-end: 0;
            z-index: 40;
            display: grid;
            gap: 0.15rem;
            min-width: 11.5rem;
            padding: 0.35rem;
            border: 1px solid color-mix(in srgb, var(--tl-blue) 16%, transparent);
            border-radius: 0.95rem;
            background: #fff;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.12), 0 2px 8px rgba(15, 23, 42, 0.04);
        }
        .tl-nav__locale-option {
            display: grid;
            grid-template-columns: 1.1rem minmax(0, 1fr) auto;
            align-items: center;
            gap: 0.55rem;
            min-height: 44px;
            padding: 0.45rem 0.65rem;
            border-radius: 0.7rem;
            color: var(--tl-text);
            font-size: 0.88rem;
            font-weight: 500;
            line-height: 1.2;
            text-decoration: none;
            transition: background-color 140ms ease, color 140ms ease;
        }
        .tl-nav__locale-option:hover,
        .tl-nav__locale-option:focus-visible { background: var(--tl-pale-blue); color: var(--tl-blue-dark); outline: none; }
        .tl-nav__locale-option.is-active { background: color-mix(in srgb, var(--tl-blue) 8%, #fff); color: var(--tl-navy); font-weight: 700; }
        .tl-nav__locale-option-indicator { display: inline-flex; align-items: center; justify-content: center; width: 1.1rem; height: 1.1rem; }
        .tl-nav__locale-option-check { width: 0.95rem; height: 0.95rem; color: var(--tl-blue); }
        .tl-nav__locale-option-label { text-transform: none; letter-spacing: normal; }
        .tl-nav__locale-option-code { color: color-mix(in srgb, var(--tl-navy) 46%, transparent); font-size: 0.68rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
        .tl-nav__locale-option.is-active .tl-nav__locale-option-code { color: color-mix(in srgb, var(--tl-blue) 72%, var(--tl-navy)); }

        .al-main { flex: 1; padding-block: 1.5rem 2rem; }
        .al-card { padding: 1.25rem; border: 1px solid var(--al-border); border-radius: 18px; background: var(--al-surface); box-shadow: var(--al-shadow); }
        .al-head { display: flex; align-items: center; gap: 0.875rem; margin-bottom: 1.25rem; }
        .al-badge { display: grid; width: 48px; height: 48px; flex: none; place-items: center; border-radius: 14px; background: var(--al-tint); color: var(--al-blue-text); }
        .al-badge svg { width: 26px; height: 26px; }
        .al-title { font-size: 1.375rem; line-height: 1.25; font-weight: 700; overflow-wrap: anywhere; }
        .al-lead { color: var(--al-muted); }

        /* Details: icon, label and value, and the row's own actions at the end. */
        .al-facts { display: grid; margin-bottom: 1.25rem; padding: 0; list-style: none; }
        .al-fact { display: grid; grid-template-columns: 22px minmax(0, 1fr) auto; gap: 0.75rem; align-items: center; padding-block: 0.75rem; }
        .al-fact + .al-fact { border-top: 1px solid var(--al-border); }
        .al-fact > svg { width: 22px; height: 22px; align-self: start; margin-top: 0.15rem; color: var(--al-blue); }
        .al-fact__label { display: block; color: var(--al-muted); font-size: 0.8125rem; font-weight: 600; line-height: 1.4; }
        .al-fact__value { display: block; font-weight: 600; overflow-wrap: anywhere; }
        .al-fact__value--name { font-size: 1.0625rem; font-weight: 700; }
        .al-fact__note { display: block; margin-top: 0.15rem; color: var(--al-blue-text); font-size: 0.8125rem; font-weight: 700; }
        .al-fact__actions { display: flex; gap: 0.5rem; }

        .al-icon-btn {
            display: inline-grid;
            width: 44px;
            height: 44px;
            place-items: center;
            padding: 0;
            border: 1px solid transparent;
            border-radius: 12px;
            background: var(--al-tint);
            color: var(--al-blue-text);
            font: inherit;
            cursor: pointer;
            -webkit-tap-highlight-color: transparent;
            transition: transform 140ms var(--al-ease-out), background-color 140ms ease;
        }
        .al-icon-btn svg { width: 22px; height: 22px; }
        .al-icon-btn:active { transform: scale(0.94); background: #DCEBF5; }
        .al-icon-btn:focus-visible { outline: 3px solid rgba(32, 128, 190, 0.5); outline-offset: 2px; }
        .al-icon-btn--whatsapp { background: var(--al-whatsapp); color: var(--al-navy); }
        .al-icon-btn--whatsapp:active { background: #1FBE5B; }

        .al-btn {
            display: flex;
            width: 100%;
            min-height: 52px;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 0 1.25rem;
            border: 1px solid transparent;
            border-radius: 12px;
            font: inherit;
            font-size: 0.975rem;
            font-weight: 700;
            line-height: 1.2;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            -webkit-tap-highlight-color: transparent;
            transition: transform 140ms var(--al-ease-out), background-color 140ms ease, box-shadow 140ms ease;
        }
        .al-btn svg { width: 20px; height: 20px; }
        .al-btn:active { transform: scale(0.98); }
        .al-btn:focus-visible { outline: 3px solid rgba(32, 128, 190, 0.5); outline-offset: 2px; }
        .al-btn--primary { background: var(--al-blue-text); color: var(--al-surface); box-shadow: 0 8px 20px rgba(32, 128, 190, 0.28); }
        .al-btn--primary:active { background: #175E8D; }
        .al-btn--whatsapp { background: var(--al-whatsapp); color: var(--al-navy); }
        .al-btn--whatsapp:active { background: #1FBE5B; }

        /* 14px bold: at 13px Manrope's hinted "T" draws narrow and the name reads "T heraLink". */
        .al-foot { padding-block: 1rem calc(1rem + env(safe-area-inset-bottom)); color: var(--al-muted); font-size: 0.875rem; font-weight: 700; text-align: center; }

        @media (min-width: 40rem) {
            .al-main { padding-block: 2.5rem 3rem; }
            .al-card { padding: 2rem; }
        }
        @media (prefers-reduced-motion: reduce) {
            .al-btn, .al-icon-btn, .tl-nav__locale-trigger, .tl-nav__locale-trigger-chevron { transition: none; }
            .al-btn:active, .al-icon-btn:active { transform: none; }
        }
    </style>
</head>
<body>
    <header class="al-bar" data-public-nav>
        <div class="al-bar__inner al-column al-gutter">
            <span class="al-logo"><img src="{{ asset('Images/Logo-dashboards.webp') }}" alt="TheraLink" decoding="async"></span>
            @include('partials.public-locale-switcher', [
                'currentLocale' => $locale,
                'localeUrls' => ['en' => '?lang=en', 'ar' => '?lang=ar'],
                'menuId' => 'al-locale-menu',
                'variant' => 'bar',
            ])
        </div>
        <div class="al-rule" aria-hidden="true"></div>
    </header>
    <script src="{{ asset('js/filament/public/public-nav.js') }}?v={{ filemtime(public_path('js/filament/public/public-nav.js')) }}" nonce="{{ $cspNonce ?? '' }}"></script>

    <main class="al-main al-column al-gutter" id="main-content">
        <section class="al-card" aria-labelledby="al-title">
            <div class="al-head">
                <span class="al-badge" aria-hidden="true">
                    @if (! $found)
                        <x-heroicon-o-link-slash />
                    @elseif ($isMap)
                        <x-heroicon-o-map-pin />
                    @else
                        <x-heroicon-o-chat-bubble-left-right />
                    @endif
                </span>
                <h1 class="al-title" id="al-title">{{ $title }}</h1>
            </div>

            @if (! $found)
                <p class="al-lead">{{ $t('gone_lead') }}</p>
            @elseif (! $hasDetails)
                <p class="al-lead">{{ $t('no_details') }}</p>
            @else
                <ul class="al-facts">
                    @if ($target->locationName !== null)
                        <li class="al-fact">
                            <x-heroicon-o-building-office-2 aria-hidden="true" />
                            <span><span class="al-fact__label">{{ $t('clinic') }}</span><bdi class="al-fact__value al-fact__value--name">{{ $target->locationName }}</bdi></span>
                        </li>
                    @endif
                    @if ($target->address !== null)
                        <li class="al-fact">
                            <x-heroicon-o-map-pin aria-hidden="true" />
                            <span>
                                <span class="al-fact__label">{{ $t('address') }}</span><bdi class="al-fact__value" data-address>{{ $target->address }}</bdi>
                                @if ($canCopy)
                                    <span class="al-fact__note" role="status" aria-live="polite" data-copy-status></span>
                                @endif
                            </span>
                            @if ($canCopy)
                                {{-- Hidden until the script below runs: without it, there is nothing to copy with. --}}
                                <span class="al-fact__actions">
                                    <button class="al-icon-btn" type="button" hidden aria-label="{{ $t('copy_address') }}" title="{{ $t('copy_address') }}" data-copy-address="{{ $target->address }}">
                                        <x-heroicon-o-clipboard-document aria-hidden="true" data-copy-idle />
                                        <x-heroicon-o-check aria-hidden="true" hidden data-copy-done />
                                    </button>
                                </span>
                            @endif
                        </li>
                    @endif
                    @if ($target->phoneDisplay !== null)
                        <li class="al-fact">
                            <x-heroicon-o-phone aria-hidden="true" />
                            <span><span class="al-fact__label">{{ $t('phone') }}</span><bdi class="al-fact__value" dir="ltr">{{ $target->phoneDisplay }}</bdi></span>
                            @if (($telUrl !== null && $primary !== 'call') || ($whatsAppUrl !== null && $primary !== 'whatsapp'))
                                <span class="al-fact__actions">
                                    @if ($telUrl !== null && $primary !== 'call')
                                        <a class="al-icon-btn" href="{{ $telUrl }}" aria-label="{{ $callLabel }}" title="{{ $callLabel }}" data-call>
                                            <x-heroicon-o-phone aria-hidden="true" />
                                        </a>
                                    @endif
                                    @if ($whatsAppUrl !== null && $primary !== 'whatsapp')
                                        <a class="al-icon-btn al-icon-btn--whatsapp" href="{{ $whatsAppUrl }}" rel="noopener noreferrer" aria-label="{{ $t('whatsapp') }}" title="{{ $t('whatsapp') }}" data-whatsapp>
                                            @include('appointment-links.whatsapp-icon')
                                        </a>
                                    @endif
                                </span>
                            @endif
                        </li>
                    @endif
                </ul>

                @if ($primary === 'maps')
                    <a class="al-btn al-btn--primary" href="{{ $mapsUrl }}" rel="noopener noreferrer" data-open-maps>
                        <x-heroicon-o-map-pin aria-hidden="true" />{{ $t('open_maps') }}
                    </a>
                @elseif ($primary === 'whatsapp')
                    <a class="al-btn al-btn--whatsapp" href="{{ $whatsAppUrl }}" rel="noopener noreferrer" data-whatsapp>
                        @include('appointment-links.whatsapp-icon'){{ $t('whatsapp') }}
                    </a>
                @elseif ($primary === 'call')
                    <a class="al-btn al-btn--primary" href="{{ $telUrl }}" data-call>
                        <x-heroicon-o-phone aria-hidden="true" />{{ $callLabel }}
                    </a>
                @endif
            @endif
        </section>
    </main>

    <footer class="al-foot al-gutter">TheraLink</footer>

    @if ($canCopy)
        <script nonce="{{ $cspNonce ?? '' }}">
            (function () {
                var button = document.querySelector('[data-copy-address]');
                var status = document.querySelector('[data-copy-status]');
                var idle = button.querySelector('[data-copy-idle]');
                var done = button.querySelector('[data-copy-done]');
                var copiedLabel = @json($t('address_copied'));
                var timer = null;

                function showCopied() {
                    idle.setAttribute('hidden', '');
                    done.removeAttribute('hidden');
                    status.textContent = copiedLabel;
                    clearTimeout(timer);
                    timer = setTimeout(function () {
                        done.setAttribute('hidden', '');
                        idle.removeAttribute('hidden');
                        status.textContent = '';
                    }, 2500);
                }

                function copyWithSelection(text) {
                    var field = document.createElement('textarea');
                    field.value = text;
                    field.setAttribute('readonly', '');
                    field.style.position = 'fixed';
                    field.style.opacity = '0';
                    document.body.appendChild(field);
                    field.select();
                    var copied = false;
                    try { copied = document.execCommand('copy'); } catch (error) { copied = false; }
                    field.remove();
                    return copied;
                }

                button.hidden = false;
                button.addEventListener('click', function () {
                    var text = button.getAttribute('data-copy-address');

                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(text).then(showCopied, function () {
                            if (copyWithSelection(text)) { showCopied(); }
                        });
                    } else if (copyWithSelection(text)) {
                        showCopied();
                    }
                });
            })();
        </script>
    @endif
</body>
</html>
