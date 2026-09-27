<?php

declare(strict_types=1);

namespace App\Core\Support\Traits;

use App\Domains\Injuries\Services\PhysioCaseSessionGuard;

trait AuthorizesPhysioPatientAccess
{
    protected function therapistUserId(): int
    {
        return (int) auth()->id();
    }

    protected function authorizePatientOwnership(int $patientId): void
    {
        app(PhysioCaseSessionGuard::class)->authorizePatientOwnership(
            $patientId,
            $this->therapistUserId(),
        );
    }

    protected function authorizeCaseBelongsToPatient(int $caseId, int $patientUserId): void
    {
        app(PhysioCaseSessionGuard::class)->authorizeCaseBelongsToPatient($caseId, $patientUserId);
    }

    protected function authorizeSessionBelongsToCase(int $sessionId, int $caseId): void
    {
        app(PhysioCaseSessionGuard::class)->authorizeSessionBelongsToCase($sessionId, $caseId);
    }
}
