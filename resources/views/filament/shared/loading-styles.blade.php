@php
    $pageLoaderCssPath = public_path('css/filament/page-loader.css');
    $pageLoaderCssVer = is_file($pageLoaderCssPath) ? (string) filemtime($pageLoaderCssPath) : (string) time();
    $loadingCssPath = public_path('css/filament/loading.css');
    $loadingCssVer = is_file($loadingCssPath) ? (string) filemtime($loadingCssPath) : (string) time();
@endphp

<link
    href="{{ asset('css/filament/page-loader.css') }}?v={{ $pageLoaderCssVer }}"
    rel="stylesheet"
>
<link
    href="{{ asset('css/filament/loading.css') }}?v={{ $loadingCssVer }}"
    rel="stylesheet"
>
