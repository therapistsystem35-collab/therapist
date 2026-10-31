<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Services\IncomeStatementReportService;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PhysioIncomeStatementController extends Controller
{
    public function __invoke(
        Request $request,
        IncomeStatementReportService $reports,
        IncomeStatementPeriodResolver $periods,
        FeatureAccessService $features,
    ): JsonResponse {
        Gate::authorize('viewStatement', Transaction::class);

        $therapistId = (int) $request->user()?->getAuthIdentifier();
        abort_if($therapistId === 0, 403);

        $validated = $request->validate([
            'period' => ['sometimes', 'string', Rule::in(['weekly', 'monthly', 'yearly'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'currency' => ['sometimes', 'string', Rule::in(['USD', 'LBP'])],
        ]);

        $criteria = new IncomeStatementPeriodCriteria(
            period: (string) ($validated['period'] ?? 'monthly'),
            dateFrom: (string) ($validated['date_from'] ?? ''),
            dateTo: (string) ($validated['date_to'] ?? ''),
        );

        [$from, $to] = $periods->resolveDateRange($criteria);
        $report = $reports->execute($therapistId, $criteria);
        $profile = $request->user()?->therapistProfile;
        $currency = (string) ($validated['currency'] ?? $profile?->currency ?? 'USD');
        if (! in_array($currency, ['USD', 'LBP'], true)) {
            $currency = 'USD';
        }

        return response()->json([
            'data' => [
                'period' => $criteria->period,
                'date_from' => $criteria->dateFrom,
                'date_to' => $criteria->dateTo,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'currency' => $currency,
                'lbp_rate' => (float) ($profile?->lbp_rate ?? 90000.0),
                'document_exports_enabled' => $features->documentExportsEnabled($therapistId),
                'total_revenue' => $report->totalRevenue,
                'total_expenses' => $report->totalExpenses,
                'net_profit' => $report->netProfit,
                'margin_percent' => $report->marginPercent,
                'expense_breakdown' => $report->expenseBreakdown,
                'series' => $report->series,
            ],
        ]);
    }
}
