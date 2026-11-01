{{--
    React public booking host (migration X2). The stylesheet is the same Vite entry the Blade flow
    uses (resources/css/booking-public.css). Step markup is the React app; booking-public.js is not
    loaded here.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}">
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
    @vite(['resources/css/booking-public.css', 'resources/js/spa/main.tsx'])
</head>
<body>
    <div id="root"></div>
</body>
</html>
