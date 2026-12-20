<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * Which session length a request is booked against (spec 6.2).
 *
 * The chosen type decides the duration, and the duration is snapshotted on the
 * request so later settings changes never move an existing booking.
 */
enum BookingPatientType: string
{
    case New = 'new';
    case Returning = 'returning';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New patient',
            self::Returning => 'Returning patient',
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
