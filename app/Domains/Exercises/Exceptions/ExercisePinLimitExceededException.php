<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Exceptions;

use RuntimeException;

final class ExercisePinLimitExceededException extends RuntimeException
{
    public static function maxReached(int $max = 15): self
    {
        return new self("You can pin at most {$max} exercises.");
    }
}
