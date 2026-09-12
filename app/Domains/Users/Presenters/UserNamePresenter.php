<?php

declare(strict_types=1);

namespace App\Domains\Users\Presenters;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

final class UserNamePresenter
{
    /**
     * Format a user's full name (first, middle, last), trimmed and separated by single spaces.
     */
    public static function format(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        return collect([$user->first_name, $user->middle_name, $user->last_name])
            ->filter(fn (?string $part): bool => $part !== null && trim($part) !== '')
            ->map(fn (string $part): string => trim($part))
            ->implode(' ');
    }

    /**
     * Format a patient's full name (via their underlying user account).
     */
    public static function formatPatient(?Patient $patient): string
    {
        if ($patient === null) {
            return '';
        }

        return self::format($patient->user);
    }

    /**
     * Get initials for a user, capitalized.
     */
    public static function initials(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        return mb_strtoupper(
            collect([$user->first_name, $user->last_name])
                ->filter(fn (?string $part): bool => $part !== null && trim($part) !== '')
                ->map(fn (string $word): string => mb_substr(trim($word), 0, 1))
                ->implode('')
        );
    }

    /**
     * Get initials for a patient, capitalized.
     */
    public static function patientInitials(?Patient $patient): string
    {
        if ($patient === null) {
            return '';
        }

        return self::initials($patient->user);
    }
}
