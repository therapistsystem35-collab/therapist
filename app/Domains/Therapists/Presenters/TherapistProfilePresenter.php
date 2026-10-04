<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Presenters;

use App\Domains\Therapists\Enums\TherapistTitle;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

final class TherapistProfilePresenter
{
    /**
     * Get the reminder display name for a therapist, falling back to account user name or 'Therapist'.
     * This is the one therapist display name: WhatsApp reminders (variable 4), booking messages and the
     * public booking pages all use it. The optional title ("Dr.") goes before the account name; a
     * custom reminder display name is used as typed.
     *
     * When `$fallbackUser` is provided and the profile has no override/linked user name,
     * the fallback user's full name is used (preserves Settings page behavior).
     */
    public static function reminderDisplayName(?TherapistProfile $profile, ?User $fallbackUser = null): string
    {
        $override = trim((string) ($profile?->reminder_display_name ?? ''));

        if ($override !== '') {
            return $override;
        }

        if ($profile !== null && $profile->user !== null) {
            return $profile->reminderDisplayName();
        }

        $accountName = trim($fallbackUser?->fullName() ?? '');

        return $accountName !== '' ? TherapistTitle::prefix($profile?->title, $accountName) : 'Therapist';
    }

    /**
     * Get the phone number associated with a therapist profile.
     */
    public static function phone(?TherapistProfile $profile): ?string
    {
        return $profile?->phone;
    }
}
