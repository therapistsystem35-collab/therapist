@php
    $flagSearchableSelectJsPath = public_path('js/shared/flag-searchable-select.js');
    $flagSearchableSelectJsVer = is_file($flagSearchableSelectJsPath) ? (string) filemtime($flagSearchableSelectJsPath) : (string) time();
@endphp

<script src="{{ asset('js/shared/flag-searchable-select.js') }}?v={{ $flagSearchableSelectJsVer }}" data-navigate-once></script>
