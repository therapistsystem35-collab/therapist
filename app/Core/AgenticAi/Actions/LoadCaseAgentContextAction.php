<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Exceptions\CaseAgentContextUnavailableException;
use App\Core\AgenticAi\Services\CaseAgentContextAssembler;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Services\PatientService;

final class LoadCaseAgentContextAction
{
    public function __construct(
        private readonly PatientService $patientService,
        private readonly InjuryService $injuryService,
        private readonly CaseAgentContextAssembler $assembler,
    ) {}

    /**
     * Backend loader for the case-agent payload.
     * Agent-facing arguments are patient_id + case_id only.
     * actingTherapistId is injected by the caller after authorize.
     *
     * @return array<string, mixed>
     */
    public function execute(LoadCaseAgentContextData $data): array
    {
        $patient = $this->patientService->findForTherapist(
            $data->patientId,
            $data->actingTherapistId,
        );

        if ($patient === null) {
            throw new CaseAgentContextUnavailableException;
        }

        $case = $this->injuryService->findOwnedCaseForTherapist(
            $data->caseId,
            (int) $patient->user_id,
            $data->actingTherapistId,
        );

        if ($case === null) {
            throw new CaseAgentContextUnavailableException;
        }

        return $this->assembler->assemble($patient, $case);
    }
}
