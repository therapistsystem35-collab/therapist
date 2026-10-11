<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Exceptions;

use RuntimeException;

final class ExerciseProgramTooLargeException extends RuntimeException
{
    public static function overLimit(int $count, int $limit): self
    {
        return new self(sprintf(
            'This session has %d exercises. The PDF can hold up to %d. Remove some exercises and try again.',
            $count,
            $limit,
        ));
    }
}
