<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Services\CaseAgentCaseAccess;
use App\Core\AgenticAi\Services\CaseAgentContextAssembler;

final class LoadCaseAgentContextAction
{
    public function __construct(
        private readonly CaseAgentCaseAccess $caseAccess,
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
        $owned = $this->caseAccess->findForAssemble($data->patientId, $data->caseId, $data->actingTherapistId);

        if ($owned === null) {
            throw new CaseAgentBriefCannotGenerateException('The case brief could not load this case.');
        }

        return $this->assembler->assemble($owned->patient, $owned->case);
    }
}
