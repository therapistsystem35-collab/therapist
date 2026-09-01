<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;

readonly class UpdateAppointmentData
{
    public function __construct(
        public int $appointmentId,
        public string $date,      // YYYY-MM-DD
        public string $time,      // HH:MM or HH:MM:SS
        public int $duration,  // minutes — therapist-defined (validated in UI/service)
        public AppointmentType $type,
        public ?int $injuryId,  // nullable — null explicitly unlinks case
        public ?string $notes,     // nullable — null explicitly clears notes
        public AppointmentLocationType $locationType,
        public ?int $therapistLocationId = null, // nullable — set for Clinic, null for Private
        public bool $updatePatient = false,
        public ?int $patientId = null,
        public ?string $guestPatientName = null,
    ) {}
}
