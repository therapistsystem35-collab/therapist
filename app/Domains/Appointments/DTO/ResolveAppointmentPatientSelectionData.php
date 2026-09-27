<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

final readonly class ResolveAppointmentPatientSelectionData
{
    public function __construct(
        public int $therapistId,
        public int $selectedPatientId,
        public string $typedGuestName,
    ) {}
}
