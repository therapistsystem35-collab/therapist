<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Exceptions;

use Exception;

final class InvalidTherapistLeadDataException extends Exception
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
