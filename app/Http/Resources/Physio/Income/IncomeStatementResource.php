<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Income;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Finance\DTO\IncomeStatementPeriodRange;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Http\Resources\CursorPageMeta;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\CursorPaginator;

/**
 * The physio income statement: the applied period, the display currency, the totals with their
 * chart series, and one cursor page of transactions. Amounts are formatted in the display currency.
 */
final class IncomeStatementResource extends JsonResource
{
    /**
     * @param  CursorPaginator<int, Transaction>  $transactions
     */
    public function __construct(
        private readonly IncomeStatementData $statement,
        private readonly IncomeStatementPeriodRange $range,
        private readonly string $period,
        private readonly string $dateFrom,
        private readonly string $dateTo,
        private readonly string $currency,
        private readonly float $lbpRate,
        private readonly CursorPaginator $transactions,
        private readonly int $transactionsTotal,
    ) {
        parent::__construct($statement);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $statement = $this->statement;

        return [
            'period' => $this->period,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'period_label' => $this->periodLabel($this->range->from, $this->range->to),
            'currency' => $this->currency,
            'symbol' => CurrencyHelper::symbol($this->currency),
            'lbp_rate' => $this->lbpRate,
            'statement' => [
                'totalRevenue' => $statement->totalRevenue,
                'totalExpenses' => $statement->totalExpenses,
                'netProfit' => $statement->netProfit,
                'marginPercent' => $statement->marginPercent,
                'expenseBreakdown' => $statement->expenseBreakdown,
                'series' => $statement->series,
                'revenue' => $this->money($statement->totalRevenue),
                'expenses' => $this->money($statement->totalExpenses),
                'profit' => $this->money($statement->netProfit),
            ],
            'transactions' => [
                'total' => $this->transactionsTotal,
                'meta' => CursorPageMeta::of($this->transactions),
                'rows' => array_map(fn (Transaction $transaction): array => $this->row($transaction), $this->transactions->items()),
            ],
        ];
    }

    /**
     * @return array{id: string, type: string, description: string, category: string|null, category_id: string, date: string, transaction_date: string, amount: string, amount_input: string}
     */
    private function row(Transaction $transaction): array
    {
        $type = $transaction->type instanceof TransactionType
            ? $transaction->type->value
            : (string) $transaction->type;
        $date = $transaction->transaction_date instanceof Carbon
            ? $transaction->transaction_date
            : Carbon::parse((string) $transaction->transaction_date);
        $description = (string) ($transaction->description ?? '');

        return [
            'id' => EncryptedId::encode((int) $transaction->id),
            'type' => $type,
            'description' => $description !== '' ? $description : (string) ($transaction->category?->name ?? '—'),
            'category' => $description !== '' ? $transaction->category?->name : null,
            'category_id' => EncryptedId::encode((int) $transaction->transaction_category_id),
            'date' => $date->format(DisplayDate::FORMAT),
            'transaction_date' => $date->toDateString(),
            'amount' => $this->money((float) $transaction->amount),
            'amount_input' => CurrencyHelper::formatAmountForEntry((float) $transaction->amount, $this->currency, $this->lbpRate),
        ];
    }

    private function money(float $amount): string
    {
        return CurrencyFormatter::format($amount, $this->currency, $this->lbpRate);
    }

    private function periodLabel(Carbon $from, Carbon $to): string
    {
        if ($from->isSameDay($to)) {
            return $from->format(DisplayDate::FORMAT);
        }

        if ($from->year === $to->year) {
            return $from->format('M j').' – '.$to->format(DisplayDate::FORMAT);
        }

        return $from->format(DisplayDate::FORMAT).' – '.$to->format(DisplayDate::FORMAT);
    }
}
