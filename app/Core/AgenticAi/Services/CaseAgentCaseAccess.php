<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\Support\CaseAgentOwnedCase;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Services\PatientService;

final class CaseAgentCaseAccess
{
    public function __construct(
        private readonly PatientService $patientService,
        private readonly InjuryService $injuryService,
    ) {}

    public function find(int $patientId, int $caseId, int $actingTherapistId): ?CaseAgentOwnedCase
    {
        $patient = $this->patientService->findForTherapist($patientId, $actingTherapistId);

        if ($patient === null) {
            return null;
        }

        $case = $this->injuryService->findOwnedCaseForTherapist(
            $caseId,
            (int) $patient->user_id,
            $actingTherapistId,
        );

        if ($case === null) {
            return null;
        }

        return new CaseAgentOwnedCase($patient, $case);
    }
}
