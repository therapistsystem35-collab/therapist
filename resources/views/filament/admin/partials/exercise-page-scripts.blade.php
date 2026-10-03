@php
    /** @var bool $include */
    $include = $include ?? false;
@endphp
@if ($include)
    @php
        $exerciseLibraryListJsPath = public_path('js/filament/shared/exercise-library-list.js');
        $adminExercisesJsPath = public_path('js/filament/admin/admin-exercises-list.js');
        $adminExerciseDetailsJsPath = public_path('js/filament/admin/admin-exercise-details.js');
        $animatedCoverJsPath = public_path('js/filament/shared/animated-cover.js');
        $exerciseLibraryListJsVer = is_file($exerciseLibraryListJsPath) ? (string) filemtime($exerciseLibraryListJsPath) : (string) time();
        $adminExercisesJsVer = is_file($adminExercisesJsPath) ? (string) filemtime($adminExercisesJsPath) : (string) time();
        $adminExerciseDetailsJsVer = is_file($adminExerciseDetailsJsPath) ? (string) filemtime($adminExerciseDetailsJsPath) : (string) time();
        $animatedCoverJsVer = is_file($animatedCoverJsPath) ? (string) filemtime($animatedCoverJsPath) : (string) time();
    @endphp
    {{-- HEAD + data-navigate-once so wire:navigate never races Alpine x-data on Exercises hops. --}}
    <script data-navigate-once src="{{ asset('js/filament/shared/exercise-library-list.js') }}?v={{ $exerciseLibraryListJsVer }}"></script>
    <script data-navigate-once src="{{ asset('js/filament/admin/admin-exercises-list.js') }}?v={{ $adminExercisesJsVer }}"></script>
    <script data-navigate-once src="{{ asset('js/filament/admin/admin-exercise-details.js') }}?v={{ $adminExerciseDetailsJsVer }}"></script>
    <script data-navigate-once src="{{ asset('js/filament/shared/animated-cover.js') }}?v={{ $animatedCoverJsVer }}"></script>
@endif
