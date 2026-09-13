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
        return $user?->fullName() ?? '';
    }

    /**
     * Format a patient's full name (via their underlying user account).
     */
    public static function formatPatient(?Patient $patient): string
    {
        return $patient?->fullName() ?? '';
    }

    /**
     * Get initials for a user, capitalized.
     *
     * Null users return "" for backward compatibility; empty-name users return "?".
     */
    public static function initials(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        return $user->initials();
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
