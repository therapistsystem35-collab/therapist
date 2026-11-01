{{--
    React login host (migration X1). Same document chrome as resources/views/auth/login.blade.php:
    no panel shell, body.auth-theme-gradient, robots noindex. Page CSS is inserted by usePageStyles
    at the slots below (css/login.css, page-loader, loading, heartbeat loader).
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
    <meta name="tl-css-slot" content="bundles">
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
