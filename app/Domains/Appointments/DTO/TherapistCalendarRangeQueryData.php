<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

final readonly class TherapistCalendarRangeQueryData
{
    public function __construct(
        public int $therapistId,
        public string $start,
        public string $end,
        public ?string $status = null,
        public ?int $patientId = null,
        public ?string $locationType = null,
        public ?string $guestName = null,
        /** An AppointmentSource value, for example `online_booking` for the calendar's "Online booked" filter. */
        public ?string $source = null,
    ) {}
}
