<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\AppointmentChainStatsData;
use App\Domains\Appointments\Interface\Repositories\IAppointmentChainStatsRepository;

/**
 * Status breakdown for the Physio appointment chain header. $date narrows it to the
 * one day the chain's date filter shows. The caller passes $localNow
 * (AppointmentUpcomingRule::localNow) so the counts and the row flags it builds from
 * the same instant always agree.
 */
final class GetPatientAppointmentChainStatsAction
{
    public function __construct(
        private readonly IAppointmentChainStatsRepository $appointments,
    ) {}

    public function execute(int $therapistId, int $patientId, ?string $date, string $localNow): AppointmentChainStatsData
    {
        return $this->appointments->statusCountsForPatient($therapistId, $patientId, $date, $date, $localNow);
    }
}
