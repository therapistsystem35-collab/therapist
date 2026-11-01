<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Core\Support\PhysioUiPrefs;
use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Services\IncomeStatementReportService;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio income statement (F15). Statement totals come from IncomeStatementReportService.
 * The transactions list is the same cursor page the Livewire table loads.
 */
final class PhysioIncomeStatementController
{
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
        $statement = $this->report->execute($therapistId, $criteria);
        $range = $this->periods->resolve($criteria);
        $profile = auth()->user()?->therapistProfile;
        $displayCurrency = (string) ($profile?->currency ?? 'USD');
        $lbpRate = (float) ($profile?->lbp_rate ?? 90000.0);
        $cursor = $this->cursor($request->input('cursor'));
        $page = $this->transactions->listTransactions($therapistId, $range->from, $range->to, 20, $cursor);

        $rows = [];

        foreach ($page->items() as $transaction) {
            $type = $transaction->type instanceof TransactionType
                ? $transaction->type->value
                : (string) $transaction->type;
            $date = $transaction->transaction_date instanceof Carbon
                ? $transaction->transaction_date
                : Carbon::parse((string) $transaction->transaction_date);
            $description = (string) ($transaction->description ?? '');

            $rows[] = [
                'id' => EncryptedId::encode((int) $transaction->id),
                'type' => $type,
                'description' => $description !== '' ? $description : (string) ($transaction->category?->name ?? '—'),
                'category' => $description !== '' ? $transaction->category?->name : null,
                'date' => $date->format('M d, Y'),
                'amount' => CurrencyFormatter::format((float) $transaction->amount, $displayCurrency, $lbpRate),
            ];
        }

        return response()->json([
            'period' => $period,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'period_label' => $this->periodLabel($range->from, $range->to),
            'currency' => $displayCurrency,
            'symbol' => CurrencyHelper::symbol($displayCurrency),
            'lbp_rate' => $lbpRate,
            'statement' => [
                'totalRevenue' => $statement->totalRevenue,
                'totalExpenses' => $statement->totalExpenses,
                'netProfit' => $statement->netProfit,
                'marginPercent' => $statement->marginPercent,
                'expenseBreakdown' => $statement->expenseBreakdown,
                'series' => $statement->series,
                'revenue' => CurrencyFormatter::format($statement->totalRevenue, $displayCurrency, $lbpRate),
                'expenses' => CurrencyFormatter::format($statement->totalExpenses, $displayCurrency, $lbpRate),
                'profit' => CurrencyFormatter::format($statement->netProfit, $displayCurrency, $lbpRate),
            ],
            'transactions' => [
                'total' => $this->transactions->countTransactions($therapistId, $range->from, $range->to),
                'per_page' => 20,
                'next_cursor' => $page->nextCursor()?->encode(),
                'prev_cursor' => $page->previousCursor()?->encode(),
                'rows' => $rows,
            ],
        ]);
    }

    public function updateCurrency(Request $request): JsonResponse
    {
        $profile = auth()->user()?->therapistProfile;
        abort_if($profile === null, 403);
        Gate::authorize('update', $profile);

        $data = $request->validate([
            'currency' => ['required', 'in:USD,LBP'],
        ]);

        $this->currency->execute(new UpdateTherapistCurrencyData(
            therapistUserId: (int) auth()->id(),
            currency: (string) $data['currency'],
            lbpRate: (float) ($profile->lbp_rate ?? 90000.0),
        ));

        return response()->json([
            'currency' => (string) $data['currency'],
            'symbol' => CurrencyHelper::symbol((string) $data['currency']),
        ]);
    }

    public function rememberPeriod(Request $request): JsonResponse
    {
        $data = $request->validate([
            'period' => ['required', 'in:weekly,monthly,yearly'],
        ]);

        PhysioUiPrefs::rememberDefaultPeriod((string) $data['period']);

        return response()->json(['period' => (string) $data['period']]);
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

    private function periodLabel(Carbon $from, Carbon $to): string
    {
        if ($from->isSameDay($to)) {
            return $from->format('M j, Y');
        }

        if ($from->year === $to->year) {
            return $from->format('M j').' – '.$to->format('M j, Y');
        }

        return $from->format('M j, Y').' – '.$to->format('M j, Y');
    }
}
