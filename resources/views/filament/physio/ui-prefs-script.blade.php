@php
    $uiPrefsJsPath = public_path('js/filament/physio-ui-prefs.js');
    $uiPrefsJsVer = is_file($uiPrefsJsPath) ? (string) filemtime($uiPrefsJsPath) : (string) time();
@endphp
<script src="{{ asset('js/filament/physio-ui-prefs.js') }}?v={{ $uiPrefsJsVer }}"></script>
