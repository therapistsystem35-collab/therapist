@php
    $loadingJsPath = public_path('js/filament/loading-actions.js');
    $loadingJsVer = is_file($loadingJsPath) ? (string) filemtime($loadingJsPath) : (string) time();
@endphp

<script data-navigate-once src="{{ asset('js/filament/loading-actions.js') }}?v={{ $loadingJsVer }}"></script>
