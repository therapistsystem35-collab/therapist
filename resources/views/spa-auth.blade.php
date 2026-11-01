{{--
    React login host (migration X1). Same document chrome as resources/views/auth/login.blade.php:
    no panel shell, body.auth-theme-gradient, robots noindex.     Page CSS is inserted by usePageStyles before the page slot
    (css/login.css, page-loader, loading, heartbeat loader).
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <x-csp-bootstrap />
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Login — TheraLink</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    @include('partials.favicon')
    <meta name="tl-css-slot" content="page">
    {{-- Turnstile allows localhost and rejects 127.0.0.1, which leaves Sign In disabled. --}}
    @if (parse_url((string) config('app.url'), PHP_URL_HOST) === 'localhost')
        <script nonce="{{ $cspNonce ?? '' }}">
            if (location.hostname === '127.0.0.1') {
                location.replace(location.href.replace('//127.0.0.1', '//localhost'));
            }
        </script>
    @endif
    <script nonce="{{ $cspNonce ?? '' }}">
        window.__theralinkSpa = @js($spaConfig);
    </script>
    @viteReactRefresh
    @vite(['resources/js/spa/main.tsx'])
</head>
<body class="auth-theme-gradient">
    <div id="root"></div>
</body>
</html>
