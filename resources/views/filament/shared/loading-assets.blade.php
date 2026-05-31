@php
    $loadingCssPath = public_path('css/filament/loading.css');
    $loadingCssVer = is_file($loadingCssPath) ? (string) filemtime($loadingCssPath) : (string) time();
@endphp

<link
    href="{{ asset('css/filament/loading.css') }}?v={{ $loadingCssVer }}"
    rel="stylesheet"
>

<x-loading.nav-progress />
