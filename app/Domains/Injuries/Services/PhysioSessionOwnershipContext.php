<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Core\Support\RequestMemo;
use App\Domains\Injuries\DTO\ResolvedPhysioSessionOwnership;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Sessions\Repositories\SessionRepository;

/**
 * Request-scoped authorize+load for patient → case → session.
 * CaseSessionPanel and its nested islands call resolve() so the ownership
 * waterfall runs once per HTTP request, not once per Livewire child.
 */
final class PhysioSessionOwnershipContext
{
    public function __construct(
        private readonly PhysioCaseSessionGuard $guard,
        private readonly PatientRepository $patientRepository,
        private readonly InjuryService $injuryService,
        private readonly SessionRepository $sessionRepository,
    ) {}

    public function resolve(
        int $patientId,
        int $caseId,
        int $sessionId,
        int $therapistUserId,
    ): ResolvedPhysioSessionOwnership {
        $memoKey = "physio.sessionOwnership.{$therapistUserId}.{$patientId}.{$caseId}.{$sessionId}";

        return RequestMemo::remember(
            $memoKey,
            function () use ($patientId, $caseId, $sessionId, $therapistUserId): ResolvedPhysioSessionOwnership {
                $this->guard->authorizePatientOwnership($patientId, $therapistUserId);

                $patient = $this->patientRepository->findForTherapist($patientId, $therapistUserId);
                if ($patient === null) {
                    abort(404);
                }

                $this->guard->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

                $case = $this->injuryService->findForPatient($caseId, (int) $patient->user_id);
                if ($case === null) {
                    abort(404);
                }

                $this->guard->authorizeSessionBelongsToCase($sessionId, $caseId);

                $session = $this->sessionRepository->findById($sessionId);
                if ($session === null || (int) $session->injury_id !== (int) $case->id) {
                    abort(404);
                }

                return new ResolvedPhysioSessionOwnership($patient, $case, $session);
            },
        );
    }
}
