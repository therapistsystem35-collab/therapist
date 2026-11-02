{{--
    React login host (migration X1 / Stage 8). Kit styles via styles/auth.css.
    No panel shell, robots noindex. Turnstile allows localhost and rejects 127.0.0.1.
--}}
<!DOCTYPE html>
<html lang="en" data-portal="auth">
<head>
    <x-csp-bootstrap />
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Login — TheraLink</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    @include('partials.favicon')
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
    @vite(['resources/js/spa/styles/auth.css', 'resources/js/spa/main.tsx'])
</head>
<body>
    <div id="root"></div>
</body>
</html>
