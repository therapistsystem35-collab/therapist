<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Repositories\InjuryRepository;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Sessions\Repositories\SessionRepository;

final class PhysioCaseSessionGuard
{
    public function __construct(
        private readonly PatientRepository $patientRepository,
        private readonly InjuryRepository $injuryRepository,
        private readonly SessionRepository $sessionRepository,
    ) {}

    public function authorizePatientOwnership(int $patientId, int $therapistUserId): void
    {
        abort_unless(
            $therapistUserId !== 0 && $this->patientRepository->therapistOwnsPatient($patientId, $therapistUserId),
            403
        );
    }

    /**
     * The case must be this patient's and opened by this therapist: a patient
     * linked to two therapists has cases from both under the same user id.
     */
    public function authorizeCaseOwnership(int $caseId, int $patientUserId, int $therapistUserId): void
    {
        abort_unless(
            $this->injuryRepository->caseBelongsToPatientAndTherapist($caseId, $patientUserId, $therapistUserId),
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
