<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\DTO\AppointmentChainStatsData;

interface IAppointmentChainStatsRepository
{
    /**
     * Counts per status for one patient of one therapist, in a single grouped query.
     * $from / $to bound `date` inclusively when given. $localNow is the practice-zone
     * wall clock (`Y-m-d H:i:s`) the upcoming count compares `date + time` against.
     */
    public function statusCountsForPatient(
        int $therapistId,
        int $patientId,
        ?string $from,
        ?string $to,
        string $localNow,
    ): AppointmentChainStatsData;
}
