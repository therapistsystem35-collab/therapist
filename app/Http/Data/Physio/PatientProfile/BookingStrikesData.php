<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientProfile;

use Spatie\LaravelData\Data;

/** GET /api/physio/patients/{patient}/booking-strikes: no-shows recorded against the patient's number. */
final class BookingStrikesData extends Data
{
    public function __construct(
        /** False when online booking is off or the patient has no phone to count against. */
        public bool $available,
        public int $strikes,
    ) {}

    public static function forCount(bool $available, int $strikes): self
    {
        return new self(available: $available, strikes: $available ? $strikes : 0);
    }
}
