<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\PhysioUiPrefs;
use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Requests\StatementPeriodRules;
use App\Domains\Finance\Services\IncomeStatementReportService;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\Requests\TherapistCurrencyRules;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\Income\IncomeStatementResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio income statement (F15). Statement totals come from IncomeStatementReportService.
 * The transactions list is a cursor page.
 */
final class PhysioIncomeStatementController
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly IncomeStatementReportService $report,
        private readonly IncomeStatementPeriodResolver $periods,
        private readonly TransactionService $transactions,
        private readonly UpdateTherapistCurrencyAction $currency,
    ) {}

    public function show(Request $request): JsonResponse
    {
        Gate::authorize('viewStatement', Transaction::class);

        [$period, $dateFrom, $dateTo] = PhysioPeriodInput::read($request);
        $therapistId = (int) auth()->id();
        $criteria = new IncomeStatementPeriodCriteria($period, $dateFrom, $dateTo);
        $range = $this->periods->resolve($criteria);
        $profile = auth()->user()?->therapistProfile;
        $cursor = $this->cursor($request->input('cursor'));

        return (new IncomeStatementResource(
            statement: $this->report->execute($therapistId, $criteria),
            range: $range,
            period: $period,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            currency: (string) ($profile?->currency ?? 'USD'),
            lbpRate: (float) ($profile?->lbp_rate ?? 90000.0),
            transactions: $this->transactions->listTransactions($therapistId, $range->from, $range->to, self::PER_PAGE, $cursor),
            transactionsTotal: $this->transactions->countTransactions($therapistId, $range->from, $range->to),
        ))->response();
    }

    public function updateCurrency(Request $request): JsonResponse
    {
        $profile = auth()->user()?->therapistProfile;
        abort_if($profile === null, 403);
        Gate::authorize('update', $profile);

        $data = $request->validate(TherapistCurrencyRules::rules());

        $this->currency->execute(new UpdateTherapistCurrencyData(
            therapistUserId: (int) auth()->id(),
            currency: (string) $data['currency'],
            lbpRate: (float) ($profile->lbp_rate ?? 90000.0),
        ));

        return MutationResultResource::of([
            'currency' => (string) $data['currency'],
            'symbol' => CurrencyHelper::symbol((string) $data['currency']),
        ]);
    }

    public function rememberPeriod(Request $request): JsonResponse
    {
        $data = $request->validate(StatementPeriodRules::rememberRules());

        PhysioUiPrefs::rememberDefaultPeriod((string) $data['period']);

        return MutationResultResource::of(['period' => (string) $data['period']]);
    }

    private function cursor(mixed $encoded): ?Cursor
    {
        if (! is_string($encoded) || $encoded === '') {
            return null;
        }

        try {
            return Cursor::fromEncoded($encoded);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'cursor' => 'That page is no longer available.',
            ]);
        }
    }
}
