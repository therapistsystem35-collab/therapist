<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Exceptions;

use LogicException;

final class ExerciseCannotBeDeleted extends LogicException
{
    public const DEFAULT_MESSAGE = 'This exercise cannot be deleted because it is linked to one or more workout sessions.';

    public static function sessionExercisesStillLinked(): self
    {
        return new self(self::DEFAULT_MESSAGE);
    }
}
