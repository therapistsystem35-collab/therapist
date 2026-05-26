<?php

namespace App\Domains\Appointments\DTO;

use App\Domains\Appointments\Enums\AppointmentType;

readonly class CreateAppointmentData
{
    public function __construct(
        public int             $therapistId,
        public int             $patientId,
        public string          $date,      // YYYY-MM-DD
        public string          $time,      // HH:MM or HH:MM:SS
        public int             $duration,  // minutes: 30 | 45 | 60 | 90
        public AppointmentType $type,
        public ?int            $injuryId,  // nullable — linked case (optional)
        public ?string         $notes,     // nullable — scheduling notes only, NOT clinical
    ) {}
}
