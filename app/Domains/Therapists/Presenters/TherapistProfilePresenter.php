<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Presenters;

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;

final class TherapistProfilePresenter
{
    /**
     * Get the reminder display name for a therapist, falling back to account user name or 'Therapist'.
     */
    public static function reminderDisplayName(?TherapistProfile $profile, ?User $fallbackUser = null): string
    {
        $override = trim((string) ($profile?->reminder_display_name ?? ''));

        if ($override !== '') {
            return $override;
        }

        $user = $profile?->user ?? $fallbackUser;
        $accountName = trim(UserNamePresenter::format($user));

        return $accountName !== '' ? $accountName : 'Therapist';
    }

    /**
     * Get the phone number associated with a therapist profile.
     */
    public static function phone(?TherapistProfile $profile): ?string
    {
        return $profile?->user?->phone;
    }
}
