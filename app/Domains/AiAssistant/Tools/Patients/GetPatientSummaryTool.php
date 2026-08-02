<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Patients;

use App\Domains\AiAssistant\Actions\GetPatientSummaryAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;

final class GetPatientSummaryTool implements IAiTool
{
    public function __construct(
        private readonly ResolveOwnedPatient $resolveOwnedPatient,
        private readonly GetPatientSummaryAction $getPatientSummaryAction,
    ) {}

    public function name(): string
    {
        return 'getPatientSummary';
    }

    public function description(): string
    {
        return 'Get a short clinical and scheduling overview for one of your patients.';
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

        $patient = $this->resolveOwnedPatient->find(
            $ctx->therapistId,
            $patientId,
            $fileNo,
        );

        if ($patient === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $summary = $this->getPatientSummaryAction->execute($patient, $ctx->therapistId);

        return ToolPayloadRedactor::redact([
            'patient_id' => (int) $patient->id,
            'name' => $patient->fullName(),
            'case_count' => $summary['case_count'],
            'active_case_titles' => $summary['active_case_titles'],
            'next_appointment' => $summary['next_appointment'],
            'last_session_date' => $summary['last_session_date'],
        ], [
            'patient_id',
            'name',
            'case_count',
            'active_case_titles',
            'next_appointment',
            'last_session_date',
        ]);
    }
}
