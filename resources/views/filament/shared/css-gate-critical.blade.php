@php
    $iconPath = public_path('Images/icon.svg');
    $iconUrl = asset('Images/icon.svg').(is_file($iconPath) ? '?v='.filemtime($iconPath) : '');
    $pageLoaderCssPath = public_path('css/filament/page-loader.css');
    $pageLoaderCss = is_file($pageLoaderCssPath) ? (string) file_get_contents($pageLoaderCssPath) : '';
@endphp
{{-- FOUC gate: hide unstyled main; inline page-loader.css so the brand mark paints before sheets load. --}}
<link rel="preload" as="image" href="{{ $iconUrl }}" type="image/svg+xml">
<style>
    html.tl-css-pending .fi-main,
    html.tl-css-pending .fi-main-ctn {
        visibility: hidden !important;
    }

{!! $pageLoaderCss !!}
</style>
<script nonce="{{ $cspNonce ?? '' }}" data-navigate-once>
    document.documentElement.classList.add('tl-css-pending');
</script>
