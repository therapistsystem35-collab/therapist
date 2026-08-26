@php
    $flagSearchableSelectJsPath = public_path('js/shared/flag-searchable-select.js');
    $flagSearchableSelectJsVer = is_file($flagSearchableSelectJsPath) ? (string) filemtime($flagSearchableSelectJsPath) : (string) time();
    $nameCapitalizeJsPath = public_path('js/shared/name-capitalize.js');
    $nameCapitalizeJsVer = is_file($nameCapitalizeJsPath) ? (string) filemtime($nameCapitalizeJsPath) : (string) time();
@endphp

<script src="{{ asset('js/shared/flag-searchable-select.js') }}?v={{ $flagSearchableSelectJsVer }}" data-navigate-once></script>
<script src="{{ asset('js/shared/name-capitalize.js') }}?v={{ $nameCapitalizeJsVer }}" data-navigate-once></script>
