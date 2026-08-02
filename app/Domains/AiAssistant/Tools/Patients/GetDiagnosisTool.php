<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Patients;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;

final class GetDiagnosisTool implements IAiTool
{
    public function __construct(
        private readonly ResolveOwnedPatient $resolveOwnedPatient,
        private readonly IInjuryService $injuryService,
    ) {}

    public function name(): string
    {
        return 'getDiagnosis';
    }

    public function description(): string
    {
        return 'Show diagnosis records for a patient\'s cases, optionally filtered by case.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'patient_id' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Patient id from a previous search or patient summary.',
                ],
                'file_no' => [
                    'type' => ['string', 'null'],
                    'description' => 'Patient file number.',
                ],
                'case_id' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Optional case id. If omitted, return diagnoses for all of the patient\'s cases.',
                ],
            ],
        ];
    }

    public function execute(array $args, ToolExecutionContext $ctx): array
    {
        try {
            ToolAuth::assertActivePhysio($ctx->therapistId);
        } catch (ToolAuthorizationException) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $patientId = isset($args['patient_id']) ? (int) $args['patient_id'] : null;
        if ($patientId !== null && $patientId <= 0) {
            $patientId = null;
        }

        $fileNo = isset($args['file_no']) ? (string) $args['file_no'] : null;
        $caseId = isset($args['case_id']) ? (int) $args['case_id'] : null;
        if ($caseId !== null && $caseId <= 0) {
            $caseId = null;
        }

        $patient = $this->resolveOwnedPatient->find(
            $ctx->therapistId,
            $patientId,
            $fileNo,
        );

        if ($patient === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $cases = $this->injuryService->listForPatient((int) $patient->user_id, $ctx->therapistId);

        if ($caseId !== null) {
            $cases = $cases->filter(
                fn (Injury $case): bool => (int) $case->id === $caseId,
            )->values();

            if ($cases->isEmpty()) {
                return ['error' => 'not_found_or_forbidden'];
            }
        }

        $diagnoses = $cases->map(fn (Injury $case): array => [
            'case_id' => (int) $case->id,
            'title' => $case->title,
            'diagnose' => $case->diagnose,
            'status' => $case->status,
        ])->values()->all();

        return ToolPayloadRedactor::redact([
            'patient_id' => (int) $patient->id,
            'diagnoses' => $diagnoses,
        ], ['patient_id', 'diagnoses']);
    }
}
