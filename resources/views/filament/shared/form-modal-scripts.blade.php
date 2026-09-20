@php
    $validationJsPath = public_path('js/filament/form-modal-validation.js');
    $therapistCreateJsPath = public_path('js/filament/Therapist/therapist-create-form.js');
    $exerciseLibraryListJsPath = public_path('js/filament/shared/exercise-library-list.js');
    $adminExercisesJsPath = public_path('js/filament/admin/admin-exercises-list.js');
    $adminExerciseDetailsJsPath = public_path('js/filament/admin/admin-exercise-details.js');
    $animatedCoverJsPath = public_path('js/filament/shared/animated-cover.js');
    $validationJsVer = is_file($validationJsPath) ? (string) filemtime($validationJsPath) : (string) time();
    $therapistCreateJsVer = is_file($therapistCreateJsPath) ? (string) filemtime($therapistCreateJsPath) : (string) time();
    $exerciseLibraryListJsVer = is_file($exerciseLibraryListJsPath) ? (string) filemtime($exerciseLibraryListJsPath) : (string) time();
    $adminExercisesJsVer = is_file($adminExercisesJsPath) ? (string) filemtime($adminExercisesJsPath) : (string) time();
    $adminExerciseDetailsJsVer = is_file($adminExerciseDetailsJsPath) ? (string) filemtime($adminExerciseDetailsJsPath) : (string) time();
    $animatedCoverJsVer = is_file($animatedCoverJsPath) ? (string) filemtime($animatedCoverJsPath) : (string) time();
@endphp

<script src="{{ asset('js/filament/form-modal-validation.js') }}?v={{ $validationJsVer }}"></script>
<script src="{{ asset('js/filament/Therapist/therapist-create-form.js') }}?v={{ $therapistCreateJsVer }}"></script>
<script src="{{ asset('js/filament/shared/animated-cover.js') }}?v={{ $animatedCoverJsVer }}"></script>
<script src="{{ asset('js/filament/shared/exercise-library-list.js') }}?v={{ $exerciseLibraryListJsVer }}"></script>
<script src="{{ asset('js/filament/admin/admin-exercises-list.js') }}?v={{ $adminExercisesJsVer }}"></script>
<script src="{{ asset('js/filament/admin/admin-exercise-details.js') }}?v={{ $adminExerciseDetailsJsVer }}"></script>
