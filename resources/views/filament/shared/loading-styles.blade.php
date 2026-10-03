@php
    /** Panels inline page-loader.css via css-gate-critical; login still needs the link. */
    $includePageLoaderCss = $includePageLoaderCss ?? true;
    $pageLoaderCssPath = public_path('css/filament/page-loader.css');
    $pageLoaderCssVer = is_file($pageLoaderCssPath) ? (string) filemtime($pageLoaderCssPath) : (string) time();
    $loadingCssPath = public_path('css/filament/loading.css');
    $loadingCssVer = is_file($loadingCssPath) ? (string) filemtime($loadingCssPath) : (string) time();
@endphp

@if ($includePageLoaderCss)
    <link
        href="{{ asset('css/filament/page-loader.css') }}?v={{ $pageLoaderCssVer }}"
        rel="stylesheet"
    >
@endif
<link
    href="{{ asset('css/filament/loading.css') }}?v={{ $loadingCssVer }}"
    rel="stylesheet"
>
