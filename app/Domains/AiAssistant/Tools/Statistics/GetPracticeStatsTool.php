<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Statistics;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Analytics\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Interface\Services\IAnalyticsService;
use Carbon\Carbon;

final class GetPracticeStatsTool implements IAiTool
{
    public function __construct(
        private readonly IAnalyticsService $analyticsService,
    ) {}

    public function name(): string
    {
        return 'getPracticeStats';
    }

    public function description(): string
    {
        return 'Show practice stats for a period: sessions, active patients, and new patients.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'start_date' => [
                    'type' => ['string', 'null'],
                    'description' => 'Period start (Y-m-d). Defaults to start of current month.',
                ],
                'end_date' => [
                    'type' => ['string', 'null'],
                    'description' => 'Period end (Y-m-d). Defaults to today.',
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

        $startDate = isset($args['start_date']) && is_string($args['start_date']) && trim($args['start_date']) !== ''
            ? trim($args['start_date'])
            : Carbon::today()->startOfMonth()->toDateString();

        $endDate = isset($args['end_date']) && is_string($args['end_date']) && trim($args['end_date']) !== ''
            ? trim($args['end_date'])
            : Carbon::today()->toDateString();

        $stats = $this->analyticsService->getStatCards(new AnalyticsFilterData(
            therapistId: $ctx->therapistId,
            from: Carbon::parse($startDate)->startOfDay(),
            to: Carbon::parse($endDate)->endOfDay(),
        ));

        return ToolPayloadRedactor::redact([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'sessions_completed' => (int) ($stats['sessions_completed'] ?? 0),
            'sessions_in_period' => (int) ($stats['sessions_in_period'] ?? 0),
            'active_patients' => (int) ($stats['active_patients'] ?? 0),
            'new_patients' => (int) ($stats['new_patients'] ?? 0),
        ], [
            'start_date',
            'end_date',
            'sessions_completed',
            'sessions_in_period',
            'active_patients',
            'new_patients',
        ]);
    }
}
