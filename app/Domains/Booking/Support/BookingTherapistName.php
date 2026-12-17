<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Users\Models\User;

/**
 * The therapist's name as patients see it on the booking pages and in booking messages. It is the
 * WhatsApp reminder display name (variable 4): the custom reminder name when set, otherwise the
 * optional title and the account name. In Arabic the leading "Dr." becomes "د." (HUS-173).
 */
final class BookingTherapistName
{
    /** The name in the language of the current page. */
    public static function for(User $therapist): string
    {
        return self::forLocale($therapist, app()->getLocale());
    }

    /**
     * The same name for a text in the patient's language: in Arabic the leading "Dr." becomes "د.", so an
     * Arabic sentence never carries the Latin title. The name itself stays as the therapist wrote it.
     */
    public static function forLocale(User $therapist, string $locale): string
    {
        $name = TherapistProfilePresenter::reminderDisplayName($therapist->therapistProfile, $therapist);

        if (BookingMessageText::normalizeLocale($locale) !== 'ar') {
            return $name;
        }

        $localized = preg_replace('/^dr\b\.?\s*/iu', __('booking.sheet.doctor_title', [], 'ar').' ', $name);

        return is_string($localized) ? $localized : $name;
    }
}
