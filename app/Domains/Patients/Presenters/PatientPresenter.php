<?php

declare(strict_types=1);

namespace App\Domains\Patients\Presenters;

use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Presenters\UserNamePresenter;

final class PatientPresenter
{
    /**
     * Format a patient's full name.
     */
    public static function fullName(?Patient $patient): string
    {
        return $patient?->fullName() ?? '';
    }

    /**
     * Get initials for a patient, capitalized.
     */
    public static function initials(?Patient $patient): string
    {
        return UserNamePresenter::patientInitials($patient);
    }

    /**
     * Get the computed age of a patient.
     */
    public static function age(?Patient $patient): int
    {
        return $patient?->age ?? 0;
    }

    /**
     * Get the phone number of a patient.
     */
    public static function phone(?Patient $patient): ?string
    {
        return $patient?->phone;
    }

    /**
     * Check if a patient has any active cases/injuries.
     */
    public static function hasActiveCase(?Patient $patient): bool
    {
        return self::hasActiveInjury($patient);
    }

    /**
     * Check if a patient has any active injury records.
     */
    public static function hasActiveInjury(?Patient $patient): bool
    {
        if ($patient === null || ! $patient->exists) {
            return false;
        }

        if ($patient->relationLoaded('injuries')) {
            return $patient->injuries->contains(function ($injury): bool {
                $status = $injury->status ?? null;
                if ($status instanceof \BackedEnum) {
                    return $status->value === 'active';
                }

                return $status === 'active';
            });
        }

        return app(PatientRepository::class)->hasActiveInjury((int) $patient->id);
    }
}
