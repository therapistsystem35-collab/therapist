@php
    $firstLetterCapitalizeJsPath = public_path('js/filament/physio/first-letter-capitalize.js');
    $firstLetterCapitalizeJsVer = is_file($firstLetterCapitalizeJsPath)
        ? (string) filemtime($firstLetterCapitalizeJsPath)
        : (string) time();
@endphp

<script src="{{ asset('js/filament/physio/first-letter-capitalize.js') }}?v={{ $firstLetterCapitalizeJsVer }}" data-navigate-once></script>
