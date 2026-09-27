<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

final readonly class DailyBriefingAppointmentRow
{
    public function __construct(
        public string $timeLabel,
        public string $patientName,
        public string $typeLabel,
        public string $status,
    ) {}
}
