{{--
    React SPA host page (migration Phase 1.4). Served at /next/{admin|physio|patient}-dashboard/… by SpaController.

    Keeps what the Filament layout gives every panel page today (resources/views/vendor/filament-panels/components/layout/base.blade.php):
    html.fi, body.fi-body.fi-panel-{panel}, the HEAD_START hooks in the same order as the PanelProviders
    (csp-bootstrap, then theme-bootstrap [physio, patient] → css-gate-critical inside spa.partials.head-styles),
    csrf meta (Echo's /broadcasting/auth reads it) and the per-request CSP nonce (Vite tags get it from AssignCspNonce).
    Alpine-only head scripts (physio sidebar-store-script, ui-prefs-script) are replaced by React hooks and not loaded.
    Panel CSS: spa.partials.head-styles (Phase 1.3).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr" class="fi">
<head>
    <x-csp-bootstrap />

    <meta charset="utf-8" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <link rel="icon" href="{{ asset('favicon.ico') }}" />
    <title>{{ $brandName }}</title>

    {{-- Phase 1.3: theme bootstrap + FOUC gate + panel CSS in today's order, with the page/bundle CSS slots. --}}
    @include('spa.partials.head-styles', ['panel' => $panel])

    <script nonce="{{ $cspNonce ?? '' }}">
        window.__theralinkSpa = @js($spaConfig);
    </script>
    @viteReactRefresh
    @vite(['resources/js/spa/main.tsx'])
</head>
<body class="fi-body fi-panel-{{ $panel }}">
    <div id="root"></div>
</body>
</html>
