<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Reports;

use App\Domains\AiAssistant\Actions\GetCaseProgressSummaryAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;

final class GetProgressSummaryTool implements IAiTool
{
    public function __construct(
        private readonly GetCaseProgressSummaryAction $getCaseProgressSummaryAction,
    ) {}

    public function name(): string
    {
        return 'getProgressSummary';
    }

    public function description(): string
    {
        return 'Show how a case is progressing: status, session count, pain trend, and discharge notes.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['case_id'],
            'properties' => [
                'case_id' => [
                    'type' => 'integer',
                    'description' => 'Case id.',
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

        $caseId = isset($args['case_id']) ? (int) $args['case_id'] : 0;
        if ($caseId <= 0) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $result = $this->getCaseProgressSummaryAction->execute($caseId, $ctx->therapistId);

        if (($result['error'] ?? null) === 'not_found_or_forbidden') {
            return ['error' => 'not_found_or_forbidden'];
        }

        return ToolPayloadRedactor::redact($result, [
            'case_id',
            'title',
            'status',
            'sessions_count',
            'pain_trend',
            'discharge_summary',
        ]);
    }
}
