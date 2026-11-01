{{--
    React SPA host page. Served at /{admin|physio|patient}-dashboard/… by SpaController.

    Keeps what the Filament layout gives every panel page today (resources/views/vendor/filament-panels/components/layout/base.blade.php):
    html.fi, an inner .fi-body.fi-panel-{panel} wrapper (Stage 9 removes it), the HEAD_START hooks in the same order as the PanelProviders
    (csp-bootstrap, then theme-bootstrap [physio, patient] → css-gate-critical inside spa.partials.head-styles),
    csrf meta (Echo's /broadcasting/auth reads it) and the per-request CSP nonce (Vite tags get it from AssignCspNonce).
    Alpine-only head scripts (physio sidebar-store-script, ui-prefs-script) are replaced by React hooks and not loaded.
    Panel CSS: spa.partials.head-styles (Phase 1.3).
--}}
@php
    $portalTheme = 'light';
    if ($panel === 'physio') {
        $storedTheme = strtolower(trim((string) (auth()->user()?->therapistProfile?->panel_theme ?? 'colored')));
        $portalTheme = in_array($storedTheme, ['colored', 'white', 'dark'], true) ? $storedTheme : 'colored';
    } elseif ($panel === 'patient') {
        $storedTheme = strtolower(trim((string) (auth()->user()?->patient?->panel_theme ?? 'colored')));
        $portalTheme = in_array($storedTheme, ['colored', 'white', 'dark', 'system', 'light'], true) ? $storedTheme : 'colored';
    }
@endphp
<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    dir="ltr"
    class="fi"
    data-portal="{{ $panel }}"
    data-theme="{{ $portalTheme }}"
>
<head>
    <x-csp-bootstrap />

    <meta charset="utf-8" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <link rel="icon" href="/favicon.ico?v={{ filemtime(public_path('favicon.ico')) }}" />
    <title>{{ $brandName }}</title>

    {{-- Theme bootstrap, FOUC gate, and the panel stylesheet. --}}
    @include('spa.partials.head-styles', ['panel' => $panel])

    <script nonce="{{ $cspNonce ?? '' }}">
        window.__theralinkSpa = @js($spaConfig);
    </script>
    @viteReactRefresh
    @vite(['resources/js/spa/main.tsx'])
</head>
<body>
    {{-- Stage 9 removes this wrapper. It keeps unmigrated page CSS matching .fi-body and .fi-panel-*. --}}
    <div class="fi-body fi-panel-{{ $panel }}">
        <div id="root"></div>
    </div>
</body>
</html>
