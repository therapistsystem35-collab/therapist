<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Patients;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ClampToolLimit;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Patients\DTO\Patient\PendingFollowUpData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;

final class ListPendingFollowUpsTool implements IAiTool
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
    ) {}

    public function name(): string
    {
        return 'listPendingFollowUps';
    }

    public function description(): string
    {
        return 'List overdue open cases that need follow-up.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'limit' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Max follow-ups (1–20). Defaults to 10.',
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

        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        $followUps = $this->patientRepository
            ->findPendingFollowUpsForTherapist($ctx->therapistId, $limit)
            ->map(static function (PendingFollowUpData $row): array {
                return [
                    'patient_id' => $row->patientId,
                    'patient_name' => $row->patientName,
                    'case_id' => $row->caseId,
                    'case_title' => $row->caseTitle,
                    'case_status' => $row->caseStatus,
                    'last_session_date' => $row->lastSessionDate?->toDateString(),
                    'days_since_last_session' => $row->daysSinceLastSession,
                ];
            })
            ->values()
            ->all();

        return ToolPayloadRedactor::redact([
            'follow_ups' => $followUps,
        ], ['follow_ups']);
    }
}
