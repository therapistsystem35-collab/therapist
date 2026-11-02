{{--
    React public booking host (migration X2 / Stage 8). Kit styles via styles/booking.css.
    Step markup is the React app; booking-public.js is not loaded here.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}" data-portal="booking">
<head>
    <x-csp-bootstrap />
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Book — TheraLink</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    @include('partials.favicon')
    <script nonce="{{ $cspNonce ?? '' }}">
        window.__theralinkSpa = @js($spaConfig);
    </script>
    @viteReactRefresh
    @vite(['resources/js/spa/styles/booking.css', 'resources/js/spa/main.tsx'])
</head>
<body>
    <div id="root"></div>
</body>
</html>
