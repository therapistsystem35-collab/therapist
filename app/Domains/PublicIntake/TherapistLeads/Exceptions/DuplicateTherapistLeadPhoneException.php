<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Exceptions;

use Exception;

final class DuplicateTherapistLeadPhoneException extends Exception
{
    public function __construct()
    {
        parent::__construct('This number is already a lead.');
    }
}
