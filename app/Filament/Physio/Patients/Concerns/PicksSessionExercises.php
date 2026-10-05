<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Exercises\Repositories\ExerciseRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * The one "exercises I can still add to this session" query, shared by the Add Exercise modal
 * and the inline row editor.
 *
 * Requires on the consuming component: an `$exercises` accessor (the session's current
 * assignments), `therapistUserId()` and a public `$exercisePickerSearch` string.
 */
trait PicksSessionExercises
{
    public const int EXERCISE_PICKER_LIMIT = 40;

    /**
     * Exercises not yet assigned to this session, narrowed by the search text and the optional
     * body area / target muscle filters. Assigned ids are excluded in SQL, before the cap.
     * When editing a row, pass the row's current library exercise id so it stays selectable.
     */
    public function availableExercisesForSelect(
        ?int $keepExerciseId = null,
        string $bodyArea = '',
        string $targetMuscle = '',
    ): Collection {
        $assignedIds = $this->exercises
            ->pluck('exercise_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->reject(static fn (int $id): bool => $id === $keepExerciseId)
            ->values()
            ->all();

        $repo = app(ExerciseRepository::class);
        $results = $repo->paginateOrSearchForPhysioSessionPicker(
            $this->therapistUserId(),
            $this->exercisePickerSearch,
            self::EXERCISE_PICKER_LIMIT,
            $bodyArea,
            $targetMuscle,
            $assignedIds,
        );

        if ($keepExerciseId !== null && ! $results->contains(
            static fn ($exercise): bool => (int) $exercise->id === $keepExerciseId
        )) {
            $kept = $repo->findById($keepExerciseId);
            if ($kept !== null) {
                $results->prepend($kept);
            }
        }

        return $results;
    }
}
