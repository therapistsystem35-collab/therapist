@php
    $uiPrefsJsPath = public_path('js/filament/physio-ui-prefs.js');
    $uiPrefsJsVer = is_file($uiPrefsJsPath) ? (string) filemtime($uiPrefsJsPath) : (string) time();
    $exercisesJsPath = public_path('js/filament/filament/exercises.js');
    $exercisesJsVer = is_file($exercisesJsPath) ? (string) filemtime($exercisesJsPath) : (string) time();
@endphp
{{-- Panel-wide so wire:navigate never races Alpine x-data on Exercises. --}}
<script data-navigate-once src="{{ asset('js/filament/physio-ui-prefs.js') }}?v={{ $uiPrefsJsVer }}"></script>
<script data-navigate-once src="{{ asset('js/filament/filament/exercises.js') }}?v={{ $exercisesJsVer }}"></script>
