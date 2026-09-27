@php
    $exerciseLibraryListJsPath = public_path('js/filament/shared/exercise-library-list.js');
    $adminExercisesJsPath = public_path('js/filament/admin/admin-exercises-list.js');
    $adminExerciseDetailsJsPath = public_path('js/filament/admin/admin-exercise-details.js');
    $exerciseLibraryListJsVer = is_file($exerciseLibraryListJsPath) ? (string) filemtime($exerciseLibraryListJsPath) : (string) time();
    $adminExercisesJsVer = is_file($adminExercisesJsPath) ? (string) filemtime($adminExercisesJsPath) : (string) time();
    $adminExerciseDetailsJsVer = is_file($adminExerciseDetailsJsPath) ? (string) filemtime($adminExerciseDetailsJsPath) : (string) time();
@endphp
{{-- Panel-wide (HEAD) so wire:navigate / late SCRIPTS_AFTER never race Alpine x-data. --}}
<script data-navigate-once src="{{ asset('js/filament/shared/exercise-library-list.js') }}?v={{ $exerciseLibraryListJsVer }}"></script>
<script data-navigate-once src="{{ asset('js/filament/admin/admin-exercises-list.js') }}?v={{ $adminExercisesJsVer }}"></script>
<script data-navigate-once src="{{ asset('js/filament/admin/admin-exercise-details.js') }}?v={{ $adminExerciseDetailsJsVer }}"></script>
