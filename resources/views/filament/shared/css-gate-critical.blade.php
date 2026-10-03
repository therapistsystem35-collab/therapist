@php
    $logoPath = public_path('Images/Logo-dashboards.svg');
    $logoUrl = asset('Images/Logo-dashboards.svg').(is_file($logoPath) ? '?v='.filemtime($logoPath) : '');
    $pageLoaderCssPath = public_path('css/filament/page-loader.css');
    $pageLoaderCss = is_file($pageLoaderCssPath) ? (string) file_get_contents($pageLoaderCssPath) : '';
@endphp
{{-- FOUC gate: hide unstyled main; inline page-loader.css so the brand mark paints before sheets load. --}}
<link rel="preload" as="image" href="{{ $logoUrl }}" type="image/svg+xml">
<style>
    html.tl-css-pending .fi-main,
    html.tl-css-pending .fi-main-ctn {
        visibility: hidden !important;
    }

{!! $pageLoaderCss !!}
</style>
{{-- Safety net below: if loading-actions.js never boots, drop the FOUC curtain. --}}
<script nonce="{{ $cspNonce ?? '' }}" data-navigate-once>
    document.documentElement.classList.add('tl-css-pending');
    window.setTimeout(function () {
        if (! document.documentElement.classList.contains('tl-css-pending')) {
            return;
        }

        document.documentElement.classList.remove('tl-css-pending');

        var gate = document.getElementById('tl-css-gate');
        if (gate) {
            gate.classList.remove('is-active', 'is-leaving');
            gate.setAttribute('aria-busy', 'false');
        }
    }, 4000);
</script>
