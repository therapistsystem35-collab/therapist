<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * Spec 10.8. Stored for the therapist's records and the audit only; never sent to the patient.
 */
enum BookingRejectReason: string
{
    case TimeUnavailable = 'time_unavailable';
    case NotTakingNew = 'not_taking_new';
    case ContactClinic = 'contact_clinic';
    case Other = 'other';

    public const int OTHER_MAX_LENGTH = 200;

    public function label(): string
    {
        return match ($this) {
            self::TimeUnavailable => 'Time no longer available',
            self::NotTakingNew => 'Not taking new patients right now',
            self::ContactClinic => 'Please contact the clinic',
            self::Other => 'Other',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
