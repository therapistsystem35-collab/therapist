<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentType;

readonly class CreateAppointmentData
{
    /**
     * @param  int  $therapistId  Therapist user id (`users.id`).
     */
    public function __construct(
        public int $therapistId,
        public ?int $patientId,
        public ?string $guestPatientName,
        public string $date,      // YYYY-MM-DD
        public string $time,      // HH:MM or HH:MM:SS
        public int $duration,  // minutes — therapist-defined (validated in UI/service)
        public AppointmentType $type,
        public ?int $injuryId,  // nullable — linked case (optional)
        public ?string $notes,     // nullable — scheduling notes only, NOT clinical
        public AppointmentLocationType $locationType,
        public ?int $therapistLocationId = null, // nullable — set for Clinic, null for Private
        // Provenance (spec 16.9.1). Trailing + defaulted so every existing caller
        // keeps working unchanged; only the booking accept path passes OnlineBooking.
        public AppointmentSource $source = AppointmentSource::Manual,
    ) {}
}
