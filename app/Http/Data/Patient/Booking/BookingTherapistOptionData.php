<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Data;

/** A therapist the viewer can book with, and for whom and where. */
final class BookingTherapistOptionData extends Data
{
    /**
     * @param  list<BookingPatientChoiceData>  $patients
     * @param  list<BookingLocationOptionData>  $locations
     */
    public function __construct(
        public int $cutoffHours,
        public string $key,
        public string $id,
        public string $name,
        public array $patients,
        public array $locations,
    ) {}
}
