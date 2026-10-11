<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exceptions;

use RuntimeException;

final class PatientRemindersTurnedOffByPatientException extends RuntimeException
{
    public static function forTherapist(): self
    {
        return new self('The patient turned appointment reminders off. Only they can turn them back on.');
    }
}
