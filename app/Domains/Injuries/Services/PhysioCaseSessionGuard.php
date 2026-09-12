<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Sessions\Interface\Repositories\ISessionRepository;

final class PhysioCaseSessionGuard
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
        private readonly IInjuryRepository $injuryRepository,
        private readonly ISessionRepository $sessionRepository,
    ) {}

    public function authorizePatientOwnership(int $patientId, int $therapistUserId): void
    {
        abort_unless(
            $therapistUserId !== 0 && $this->patientRepository->therapistOwnsPatient($patientId, $therapistUserId),
            403
        );
    }

    public function authorizeCaseBelongsToPatient(int $caseId, int $patientUserId): void
    {
        abort_unless(
            $this->injuryRepository->caseBelongsToPatient($caseId, $patientUserId),
            403
        );
    }

    public function authorizeSessionBelongsToCase(int $sessionId, int $caseId): void
    {
        abort_unless(
            $this->sessionRepository->sessionBelongsToCase($sessionId, $caseId),
            403
        );
    }

    public function isCaseClosed(?Injury $case): bool
    {
        return $case !== null && CaseMutationGuard::isClosed($case);
    }

    public function assertCaseOpen(Injury $case, string $message = 'This case is closed. Reopen the case to make changes.'): void
    {
        CaseMutationGuard::assertOpen($case, $message);
    }
}
