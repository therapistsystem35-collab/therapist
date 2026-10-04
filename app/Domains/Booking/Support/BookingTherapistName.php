<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Users\Models\User;

/**
 * The therapist's name as patients see it on the booking pages and in booking messages. It is exactly
 * the WhatsApp reminder display name (variable 4): the custom reminder name when set, otherwise the
 * optional title and the account name.
 */
final class BookingTherapistName
{
    public static function for(User $therapist): string
    {
        return TherapistProfilePresenter::reminderDisplayName($therapist->therapistProfile, $therapist);
    }
}
