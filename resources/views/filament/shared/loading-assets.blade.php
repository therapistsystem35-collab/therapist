@php
    $loadingCssPath = public_path('css/filament/loading.css');
    $loadingCssVer = is_file($loadingCssPath) ? (string) filemtime($loadingCssPath) : (string) time();
    $loadingJsPath = public_path('js/filament/loading-actions.js');
    $loadingJsVer = is_file($loadingJsPath) ? (string) filemtime($loadingJsPath) : (string) time();
@endphp

<link
    href="{{ asset('css/filament/loading.css') }}?v={{ $loadingCssVer }}"
    rel="stylesheet"
>

<script src="{{ asset('js/filament/loading-actions.js') }}?v={{ $loadingJsVer }}"></script>

<x-loading.nav-progress />
