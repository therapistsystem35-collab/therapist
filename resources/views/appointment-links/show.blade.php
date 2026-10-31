{{-- Behind the map and contact buttons of WhatsApp appointment messages. The message itself is
     bilingual, so this page is too: English first, then Arabic. Needs: $target (AppointmentLinkTarget), $purpose. --}}
@php
    $found = $target->found;
    $hasDetails = $target->address !== null || $target->phoneDisplay !== null;
@endphp
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>TheraLink</title>
    @include('partials.favicon')
    {{-- Self contained: no Vite entry and no script, so the page works with nothing built. --}}
    <style>
        :root {
            --tl-blue: #207FBF;
            --tl-text: #1F2A37;
            --tl-muted: #4B5563;
            --tl-surface: #FFFFFF;
            --tl-border: rgba(31, 42, 55, 0.1);
            --tl-pale-blue: #E9F2F9;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            color: var(--tl-text);
            background: linear-gradient(180deg, #EEF6FB 0, var(--tl-surface) 28rem) no-repeat, var(--tl-surface);
            font: 400 1rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Arabic", sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        main { width: 100%; max-width: 640px; margin: 0 auto; padding: 2rem max(1rem, env(safe-area-inset-left), env(safe-area-inset-right)); }
        h1, p { margin: 0; overflow-wrap: anywhere; }
        .al-card { margin-bottom: 1rem; padding: 1.25rem; background: var(--tl-surface); border: 1px solid var(--tl-border); border-radius: 18px; box-shadow: 0 18px 40px rgba(31, 42, 55, 0.1); }
        .al-title { margin-bottom: 0.5rem; font-size: 1.25rem; line-height: 1.25; font-weight: 700; }
        .al-muted { color: var(--tl-muted); }
        .al-lead { margin-bottom: 1rem; }
        .al-name { margin-bottom: 0.25rem; font-weight: 700; }
        .al-line { margin-bottom: 0.75rem; }
        .al-actions { display: flex; flex-wrap: wrap; gap: 0.5rem; }
        .al-btn { display: inline-flex; min-height: 50px; align-items: center; justify-content: center; padding: 0 22px; border: 1px solid var(--tl-border); border-radius: 12px; background: var(--tl-surface); color: var(--tl-blue); font-weight: 700; font-size: 0.95rem; text-decoration: none; }
        .al-btn:active { border-color: var(--tl-blue); background: var(--tl-pale-blue); }
        .al-btn:focus-visible { outline: 3px solid rgba(32, 127, 191, 0.45); outline-offset: 2px; }
    </style>
</head>
<body>
    <main id="main-content">
        @foreach (['en', 'ar'] as $lang)
            <section class="al-card" lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}" data-lang="{{ $lang }}">
                @if (! $found)
                    <h1 class="al-title">{{ __('appointment_links.gone_title', [], $lang) }}</h1>
                    <p class="al-muted">{{ __('appointment_links.gone_lead', [], $lang) }}</p>
                @else
                    <h1 class="al-title">{{ __('appointment_links.title', [], $lang) }}</h1>
                    @if (! $hasDetails)
                        <p class="al-muted">{{ __('appointment_links.no_details', [], $lang) }}</p>
                    @else
                        <p class="al-lead al-muted">{{ __('appointment_links.'.($purpose === 'map' ? 'map_lead' : 'contact_lead'), [], $lang) }}</p>
                        @if ($target->locationName !== null)
                            <p class="al-name">{{ $target->locationName }}</p>
                        @endif
                        @if ($target->address !== null)
                            <p class="al-line"><span class="al-muted">{{ __('appointment_links.address', [], $lang) }}:</span> {{ $target->address }}</p>
                        @endif
                        @if ($target->phoneDisplay !== null)
                            <p class="al-line"><span class="al-muted">{{ __('appointment_links.phone', [], $lang) }}:</span> <span dir="ltr">{{ $target->phoneDisplay }}</span></p>
                            @if ($target->phoneE164 !== null)
                                <p class="al-actions">
                                    <a class="al-btn" href="tel:{{ $target->phoneE164 }}">{{ __('appointment_links.call', [], $lang) }}</a>
                                    <a class="al-btn" href="https://wa.me/{{ ltrim($target->phoneE164, '+') }}" rel="noopener noreferrer">{{ __('appointment_links.whatsapp', [], $lang) }}</a>
                                </p>
                            @endif
                        @endif
                    @endif
                @endif
            </section>
        @endforeach
    </main>
</body>
</html>
