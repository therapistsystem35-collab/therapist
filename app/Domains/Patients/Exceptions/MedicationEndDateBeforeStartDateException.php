<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

class MedicationEndDateBeforeStartDateException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Medication end date must be on or after the start date.');
    }
}
