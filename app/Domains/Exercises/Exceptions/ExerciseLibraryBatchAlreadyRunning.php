<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Exceptions;

use RuntimeException;

final class ExerciseLibraryBatchAlreadyRunning extends RuntimeException
{
    public static function forAdmin(): self
    {
        return new self('A library import/backfill is already running.');
    }
}
