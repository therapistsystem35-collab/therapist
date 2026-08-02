<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Sessions;

use App\Domains\AiAssistant\Actions\GetSessionSummaryForTherapistAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;

final class GetSessionSummaryTool implements IAiTool
{
    public function __construct(
        private readonly GetSessionSummaryForTherapistAction $getSessionSummaryForTherapistAction,
    ) {}

    public function name(): string
    {
        return 'getSessionSummary';
    }

    public function description(): string
    {
        return 'Show details for a specific session in your practice.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['session_id'],
            'properties' => [
                'session_id' => [
                    'type' => 'integer',
                    'description' => 'Session id.',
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

        $sessionId = isset($args['session_id']) ? (int) $args['session_id'] : 0;
        if ($sessionId <= 0) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $result = $this->getSessionSummaryForTherapistAction->execute(
            $sessionId,
            $ctx->therapistId,
        );

        if (($result['error'] ?? null) === 'not_found_or_forbidden') {
            return ['error' => 'not_found_or_forbidden'];
        }

        return ToolPayloadRedactor::redact($result, [
            'session_id',
            'case_id',
            'date',
            'pain_level_before',
            'pain_level_after',
            'progression_evaluation',
            'notes',
            'exercises_count',
        ]);
    }
}
