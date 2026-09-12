<?php

declare(strict_types=1);

namespace App\Domains\Patients\Presenters;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Presenters\UserNamePresenter;

final class PatientPresenter
{
    /**
     * Format a patient's full name.
     */
    public static function fullName(?Patient $patient): string
    {
        return UserNamePresenter::formatPatient($patient);
    }

    /**
     * Get initials for a patient, capitalized.
     */
    public static function initials(?Patient $patient): string
    {
        return UserNamePresenter::patientInitials($patient);
    }
}
