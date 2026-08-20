@php
    $faviconVersion = filemtime(public_path('favicon.ico'));
@endphp
<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}?v={{ $faviconVersion }}" sizes="any">
<link rel="icon" type="image/png" href="{{ asset('favicon-32x32.png') }}?v={{ $faviconVersion }}" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v={{ $faviconVersion }}">
