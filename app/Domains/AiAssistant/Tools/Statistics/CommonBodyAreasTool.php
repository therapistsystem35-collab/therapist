<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Statistics;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ClampToolLimit;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Analytics\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Interface\Services\IAnalyticsService;
use Carbon\Carbon;

final class CommonBodyAreasTool implements IAiTool
{
    public function __construct(
        private readonly IAnalyticsService $analyticsService,
    ) {}

    public function name(): string
    {
        return 'commonBodyAreas';
    }

    public function description(): string
    {
        return 'Find the most common injury body areas in your practice for a period.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'start_date' => [
                    'type' => ['string', 'null'],
                    'description' => 'Optional period start (Y-m-d). Defaults to start of current month.',
                ],
                'end_date' => [
                    'type' => ['string', 'null'],
                    'description' => 'Optional period end (Y-m-d). Defaults to today.',
                ],
                'limit' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Max body areas (1–20). Defaults to 10.',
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

        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        $result = $this->analyticsService->getBodyAreas(new AnalyticsFilterData(
            therapistId: $ctx->therapistId,
            from: Carbon::parse($startDate)->startOfDay(),
            to: Carbon::parse($endDate)->endOfDay(),
        ));

        $labels = $result['labels'] ?? [];
        $counts = $result['counts'] ?? [];
        $bodyAreas = [];

        foreach ($labels as $index => $label) {
            $bodyAreas[] = [
                'body_area' => (string) $label,
                'count' => (int) ($counts[$index] ?? 0),
            ];
        }

        $bodyAreas = array_slice($bodyAreas, 0, $limit);

        return ToolPayloadRedactor::redact([
            'body_areas' => $bodyAreas,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ], ['body_areas', 'start_date', 'end_date']);
    }
}
