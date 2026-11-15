<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Exceptions;

use Exception;

final class DuplicateTherapistLeadInstagramException extends Exception
{
    public function __construct()
    {
        parent::__construct('This Instagram handle is already a lead.');
    }
}
