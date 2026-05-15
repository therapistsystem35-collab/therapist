<?php

declare(strict_types=1);

namespace App\Http\Controllers\Physio;

use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ExerciseLibraryJsonController
{
    public function __invoke(IExerciseRepository $exerciseRepository): JsonResponse
    {
        Gate::authorize('viewAny', Exercise::class);

        $therapistUserId = (int) auth()->id();

        $rows = $exerciseRepository
            ->listForPhysioTherapistOrderedByName($therapistUserId)
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, $therapistUserId))
            ->values()
            ->all();

        return response()->json($rows);
    }
}
