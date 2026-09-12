<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

final readonly class TherapistAppointmentStatsData
{
    public function __construct(
        public int $todayCount,
        public int $remainingWeekCount,
        public int $missedWeekCount,
    ) {}
}
