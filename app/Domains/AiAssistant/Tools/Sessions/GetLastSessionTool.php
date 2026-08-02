<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Sessions;

use App\Domains\AiAssistant\Actions\GetLastSessionForCaseAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;

final class GetLastSessionTool implements IAiTool
{
    public function __construct(
        private readonly ResolveOwnedPatient $resolveOwnedPatient,
        private readonly GetLastSessionForCaseAction $getLastSessionForCaseAction,
    ) {}

    public function name(): string
    {
        return 'getLastSession';
    }

    public function description(): string
    {
        return 'Show the most recent session for a patient, optionally limited to one case.';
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
                    'description' => 'Optional case id.',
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

        $result = $this->getLastSessionForCaseAction->execute(
            $patient,
            $ctx->therapistId,
            $caseId,
        );

        if (is_array($result) && ($result['error'] ?? null) === 'not_found_or_forbidden') {
            return ['error' => 'not_found_or_forbidden'];
        }

        if ($result === null) {
            return ToolPayloadRedactor::redact(['session' => null], ['session']);
        }

        return ToolPayloadRedactor::redact([
            'session' => $result,
        ], ['session']);
    }
}
