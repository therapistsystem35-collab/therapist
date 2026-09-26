@php
    $uiPrefsJsPath = public_path('js/filament/physio-ui-prefs.js');
    $uiPrefsJsVer = is_file($uiPrefsJsPath) ? (string) filemtime($uiPrefsJsPath) : (string) time();
    $exerciseLibraryListJsPath = public_path('js/filament/shared/exercise-library-list.js');
    $exerciseLibraryListJsVer = is_file($exerciseLibraryListJsPath) ? (string) filemtime($exerciseLibraryListJsPath) : (string) time();
    $exercisesJsPath = public_path('js/filament/filament/exercises.js');
    $exercisesJsVer = is_file($exercisesJsPath) ? (string) filemtime($exercisesJsPath) : (string) time();
    $animatedCoverJsPath = public_path('js/filament/shared/animated-cover.js');
    $animatedCoverJsVer = is_file($animatedCoverJsPath) ? (string) filemtime($animatedCoverJsPath) : (string) time();
@endphp
{{-- Panel-wide so wire:navigate never races Alpine x-data on Exercises. --}}
<script data-navigate-once src="{{ asset('js/filament/physio-ui-prefs.js') }}?v={{ $uiPrefsJsVer }}"></script>
<script data-navigate-once src="{{ asset('js/filament/shared/exercise-library-list.js') }}?v={{ $exerciseLibraryListJsVer }}"></script>
<script data-navigate-once src="{{ asset('js/filament/filament/exercises.js') }}?v={{ $exercisesJsVer }}"></script>
<script data-navigate-once src="{{ asset('js/filament/shared/animated-cover.js') }}?v={{ $animatedCoverJsVer }}"></script>
