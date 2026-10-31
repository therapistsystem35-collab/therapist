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
    @vite(['resources/css/booking-public.css'])
</head>
<body class="flex flex-col font-sans text-base leading-relaxed text-tl-text antialiased">
    <main class="tlb-gutter mx-auto w-full max-w-[640px] flex-1 py-8" id="main-content">
        @foreach (['en', 'ar'] as $lang)
            <section class="tlb-card mb-4 p-5" lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}" data-lang="{{ $lang }}">
                @if (! $found)
                    <h1 class="mb-2 text-xl leading-tight font-bold">{{ __('appointment_links.gone_title', [], $lang) }}</h1>
                    <p class="m-0 text-tl-muted">{{ __('appointment_links.gone_lead', [], $lang) }}</p>
                @else
                    <h1 class="mb-2 text-xl leading-tight font-bold">{{ __('appointment_links.title', [], $lang) }}</h1>
                    @if (! $hasDetails)
                        <p class="m-0 text-tl-muted">{{ __('appointment_links.no_details', [], $lang) }}</p>
                    @else
                        <p class="mb-4 text-tl-muted">{{ __('appointment_links.'.($purpose === 'map' ? 'map_lead' : 'contact_lead'), [], $lang) }}</p>
                        @if ($target->locationName !== null)
                            <p class="mb-1 font-bold">{{ $target->locationName }}</p>
                        @endif
                        @if ($target->address !== null)
                            <p class="mb-3"><span class="text-tl-muted">{{ __('appointment_links.address', [], $lang) }}:</span> {{ $target->address }}</p>
                        @endif
                        @if ($target->phoneDisplay !== null)
                            <p class="mb-3"><span class="text-tl-muted">{{ __('appointment_links.phone', [], $lang) }}:</span> <span dir="ltr">{{ $target->phoneDisplay }}</span></p>
                            @if ($target->phoneE164 !== null)
                                <p class="m-0 flex flex-wrap gap-2">
                                    <a class="tlb-btn tlb-btn--secondary" href="tel:{{ $target->phoneE164 }}">{{ __('appointment_links.call', [], $lang) }}</a>
                                    <a class="tlb-btn tlb-btn--secondary" href="https://wa.me/{{ ltrim($target->phoneE164, '+') }}" rel="noopener noreferrer">{{ __('appointment_links.whatsapp', [], $lang) }}</a>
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
