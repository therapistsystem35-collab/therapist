<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

class PatientHasClaimedAccountException extends RuntimeException
{
    public function __construct(?string $message = null)
    {
        parent::__construct(
            $message ?? 'This patient has an active account and cannot be removed.',
        );
    }
}
