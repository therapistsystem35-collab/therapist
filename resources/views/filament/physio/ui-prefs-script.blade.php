@php
    $uiPrefsJsPath = public_path('js/filament/physio-ui-prefs.js');
    $uiPrefsJsVer = is_file($uiPrefsJsPath) ? (string) filemtime($uiPrefsJsPath) : (string) time();
@endphp
<script data-navigate-once src="{{ asset('js/filament/physio-ui-prefs.js') }}?v={{ $uiPrefsJsVer }}"></script>
