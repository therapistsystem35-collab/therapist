@php
    $scrollbarCssPath = public_path('css/filament/shared/scrollbar.css');
    $scrollbarCssVer = is_file($scrollbarCssPath) ? (string) filemtime($scrollbarCssPath) : (string) time();
@endphp

<link
    href="{{ asset('css/filament/shared/scrollbar.css') }}?v={{ $scrollbarCssVer }}"
    rel="stylesheet"
>
