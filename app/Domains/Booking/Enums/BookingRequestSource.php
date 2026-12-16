<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * Where a request came from (spec 16.5).
 *
 * `PatientPortal` requests skip OTP and identity, because the patient is already
 * authenticated and their record is known (spec 8.3).
 */
enum BookingRequestSource: string
{
    case PublicLink = 'public_link';
    case PatientPortal = 'patient_portal';

    public function label(): string
    {
        return match ($this) {
            self::PublicLink => 'Booking link',
            self::PatientPortal => 'Patient portal',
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
