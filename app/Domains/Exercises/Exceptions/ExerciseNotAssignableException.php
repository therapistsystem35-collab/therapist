<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Exceptions;

use RuntimeException;

/**
 * Thrown when a therapist tries to newly assign an exercise that is not
 * available to them: deactivated for them, admin-deactivated, or another
 * therapist's private custom exercise.
 */
final class ExerciseNotAssignableException extends RuntimeException
{
    public static function forExercise(int $exerciseId): self
    {
        return new self('This exercise is not available to assign. It may be deactivated in your library.');
    }
}
