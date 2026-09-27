<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

final class InvalidPinnedPatientOrderException extends RuntimeException
{
    public static function mismatch(): self
    {
        return new self('Pinned patient order does not match your current pinned set.');
    }
}
