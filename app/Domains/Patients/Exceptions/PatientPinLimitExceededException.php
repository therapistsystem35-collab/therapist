<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

final class PatientPinLimitExceededException extends RuntimeException
{
    public static function maxReached(int $max = 10): self
    {
        return new self("You can pin at most {$max} patients.");
    }
}
