<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Exercises\Actions\AssertExerciseAssignableAction;
use App\Domains\Exercises\Exceptions\ExerciseNotAssignableException;
use Illuminate\Validation\ValidationException;

/**
 * Server-side guard for newly assigning a library exercise to a session.
 *
 * The picker only offers exercises that are effectively active for this
 * therapist, but the submitted exercise id is client state and can be forged.
 * Run this on add and on exercise swap only: an edit that keeps the same
 * exercise must keep working even after that exercise is deactivated.
 */
trait GuardsAssignableExercise
{
    /**
     * @throws ValidationException
     */
    protected function assertAssignable(int $therapistUserId, int $exerciseId, string $errorKey = 'exerciseForm_exercise_id'): void
    {
        try {
            app(AssertExerciseAssignableAction::class)->execute($therapistUserId, $exerciseId);
        } catch (ExerciseNotAssignableException $exception) {
            throw ValidationException::withMessages([
                $errorKey => $exception->getMessage(),
            ]);
        }
    }
}
