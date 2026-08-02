<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Finance;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Finance\Interface\Services\ITransactionService;
use Carbon\Carbon;

final class GetIncomeSummaryTool implements IAiTool
{
    public function __construct(
        private readonly ITransactionService $transactionService,
    ) {}

    public function name(): string
    {
        return 'getIncomeSummary';
    }

    public function description(): string
    {
        return 'Show revenue, expenses, and net profit for a date range.';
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

        $totals = $this->transactionService->getCachedStatCardTotals(
            $ctx->therapistId,
            Carbon::parse($startDate)->startOfDay(),
            Carbon::parse($endDate)->endOfDay(),
        );

        return ToolPayloadRedactor::redact([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_revenue' => (float) ($totals['totalRevenue'] ?? 0),
            'total_expenses' => (float) ($totals['totalExpenses'] ?? 0),
            'net_profit' => (float) ($totals['netProfit'] ?? 0),
            'margin_percent' => (float) ($totals['marginPercent'] ?? 0),
        ], [
            'start_date',
            'end_date',
            'total_revenue',
            'total_expenses',
            'net_profit',
            'margin_percent',
        ]);
    }
}
