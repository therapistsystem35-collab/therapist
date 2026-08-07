<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;

final class PatientPracticeSettingGuard
{
    public static function requiredMessage(): string
    {
        return 'Select at least one practice setting: Clinic patient or Private patient.';
    }

    public static function hasAny(bool $isClinicPatient, bool $isPrivatePatient): bool
    {
        return $isClinicPatient || $isPrivatePatient;
    }

    public static function assertAtLeastOne(bool $isClinicPatient, bool $isPrivatePatient): void
    {
        if (! self::hasAny($isClinicPatient, $isPrivatePatient)) {
            throw new PatientPracticeSettingRequiredException(self::requiredMessage());
        }
    }
}
