<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

final class PatientPracticeSettingRequiredException extends RuntimeException
{
    public function __construct(string $message = 'Select at least one practice setting: Clinic patient or Private patient.')
    {
        parent::__construct($message);
    }
}
