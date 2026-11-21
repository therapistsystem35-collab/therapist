<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Exceptions;

use Exception;

final class DuplicateTherapistLeadEmailException extends Exception
{
    public function __construct()
    {
        parent::__construct('This email is already a lead.');
    }
}
