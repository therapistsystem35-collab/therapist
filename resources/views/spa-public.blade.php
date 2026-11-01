{{--
    React host for the public pages outside the panels (X4 appointment links, X5 exercise share, X6 errors).
    Each page passes the same stylesheet the Blade page uses. The markup is the React app.
--}}
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <x-csp-bootstrap />
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    @if ($themeColor)
        <meta name="theme-color" content="{{ $themeColor }}">
    @endif
    <title>{{ $title }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    @include('partials.favicon')
    <script nonce="{{ $cspNonce ?? '' }}">
        window.__theralinkSpa = @js($spaConfig);
    </script>
    @viteReactRefresh
    @vite($vite)
    @foreach ($stylesheets as $sheet)
        <link rel="stylesheet" href="{{ asset($sheet) }}?v={{ @filemtime(public_path($sheet)) ?: time() }}">
    @endforeach
</head>
<body class="{{ $bodyClass }}">
    <div id="root"></div>
</body>
</html>
