@php
    use App\Filament\Admin\Pages\ExerciseDetails;
    use App\Filament\Admin\Pages\Exercises;
    use Livewire\Livewire;

    $component = Livewire::current();
    $isList = $component instanceof Exercises;
    $isDetails = $component instanceof ExerciseDetails;

    $exerciseLibraryListJsPath = public_path('js/filament/shared/exercise-library-list.js');
    $adminExercisesJsPath = public_path('js/filament/admin/admin-exercises-list.js');
    $adminExerciseDetailsJsPath = public_path('js/filament/admin/admin-exercise-details.js');
    $exerciseLibraryListJsVer = is_file($exerciseLibraryListJsPath) ? (string) filemtime($exerciseLibraryListJsPath) : (string) time();
    $adminExercisesJsVer = is_file($adminExercisesJsPath) ? (string) filemtime($adminExercisesJsPath) : (string) time();
    $adminExerciseDetailsJsVer = is_file($adminExerciseDetailsJsPath) ? (string) filemtime($adminExerciseDetailsJsPath) : (string) time();
@endphp

@if ($isList)
    <script data-navigate-once src="{{ asset('js/filament/shared/exercise-library-list.js') }}?v={{ $exerciseLibraryListJsVer }}"></script>
    <script data-navigate-once src="{{ asset('js/filament/admin/admin-exercises-list.js') }}?v={{ $adminExercisesJsVer }}"></script>
@endif

@if ($isDetails)
    <script data-navigate-once src="{{ asset('js/filament/admin/admin-exercise-details.js') }}?v={{ $adminExerciseDetailsJsVer }}"></script>
@endif
