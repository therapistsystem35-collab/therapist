@include('filament.physio.partials.modal-draft-js')

@php
    $exerciseLibraryListJsPath = public_path('js/filament/shared/exercise-library-list.js');
    $exercisesJsPath = public_path('js/filament/filament/exercises.js');
    $animatedCoverJsPath = public_path('js/filament/shared/animated-cover.js');
    $exerciseLibraryListJsVer = is_file($exerciseLibraryListJsPath) ? (string) filemtime($exerciseLibraryListJsPath) : (string) time();
    $exercisesJsVer = is_file($exercisesJsPath) ? (string) filemtime($exercisesJsPath) : (string) time();
    $animatedCoverJsVer = is_file($animatedCoverJsPath) ? (string) filemtime($animatedCoverJsPath) : (string) time();
@endphp

{{-- @assets: Livewire SPA waits for these before activating Exercises (avoids physioExercisesPage race). --}}
@assets
    <script data-navigate-once src="{{ asset('js/filament/shared/exercise-library-list.js') }}?v={{ $exerciseLibraryListJsVer }}"></script>
    <script data-navigate-once src="{{ asset('js/filament/filament/exercises.js') }}?v={{ $exercisesJsVer }}"></script>
    <script data-navigate-once src="{{ asset('js/filament/shared/animated-cover.js') }}?v={{ $animatedCoverJsVer }}"></script>
@endassets
