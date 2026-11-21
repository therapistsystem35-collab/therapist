<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\Interface\IRecentPatientsService;

/**
 * Called once from a Physio patient page's mount(), after access is confirmed.
 */
final class RecordRecentPatientAction
{
    public function __construct(
        private readonly IRecentPatientsService $recentPatientsService,
    ) {}

    public function execute(int $therapistUserId, int $patientId): void
    {
        $this->recentPatientsService->record($therapistUserId, $patientId);
    }
}
