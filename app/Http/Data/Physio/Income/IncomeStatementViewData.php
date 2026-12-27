<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Income;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Finance\DTO\IncomeStatementPeriodRange;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Http\Data\Shared\CursorPageMetaData;
use Carbon\Carbon;
use Illuminate\Pagination\CursorPaginator;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/income-statement: the statement for a period, with a cursor page of its transactions. */
#[MapOutputName(SnakeCaseMapper::class)]
final class IncomeStatementViewData extends Data
{
    public function __construct(
        public string $period,
        public string $dateFrom,
        public string $dateTo,
        public string $periodLabel,
        public string $currency,
        public string $symbol,
        public float $lbpRate,
        public StatementTotalsData $statement,
        public StatementTransactionsData $transactions,
    ) {}

    /**
     * @param  CursorPaginator<int, Transaction>  $transactions
     */
    public static function forStatement(
        IncomeStatementData $statement,
        IncomeStatementPeriodRange $range,
        string $period,
        string $dateFrom,
        string $dateTo,
        string $currency,
        float $lbpRate,
        CursorPaginator $transactions,
        int $transactionsTotal,
    ): self {
        $money = static fn (float $amount): string => CurrencyFormatter::format($amount, $currency, $lbpRate);

        return new self(
            period: $period,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            periodLabel: self::periodLabel($range->from, $range->to),
            currency: $currency,
            symbol: CurrencyHelper::symbol($currency),
            lbpRate: $lbpRate,
            statement: new StatementTotalsData(
                totalRevenue: $statement->totalRevenue,
                totalExpenses: $statement->totalExpenses,
                netProfit: $statement->netProfit,
                marginPercent: $statement->marginPercent,
                expenseBreakdown: array_map(static fn (array $row): ExpenseShareData => new ExpenseShareData((string) $row['category'], (float) $row['total']), $statement->expenseBreakdown),
                series: array_map(static fn (array $row): IncomeSeriesPointData => new IncomeSeriesPointData((string) $row['label'], (float) $row['income'], (float) $row['expense']), $statement->series),
                revenue: $money($statement->totalRevenue),
                expenses: $money($statement->totalExpenses),
                profit: $money($statement->netProfit),
            ),
            transactions: new StatementTransactionsData(
                total: $transactionsTotal,
                meta: CursorPageMetaData::forPage($transactions),
                rows: array_map(
                    static fn (Transaction $transaction): IncomeTransactionData => self::row($transaction, $currency, $lbpRate),
                    $transactions->items(),
                ),
            ),
        );
    }

    private static function row(Transaction $transaction, string $currency, float $lbpRate): IncomeTransactionData
    {
        $type = $transaction->type->value;
        $date = $transaction->transaction_date;
        $description = (string) ($transaction->description ?? '');

        return new IncomeTransactionData(
            id: EncryptedId::encode((int) $transaction->id),
            type: $type,
            description: $description !== '' ? $description : (string) ($transaction->category->name ?? '—'),
            category: $description !== '' ? $transaction->category?->name : null,
            categoryId: EncryptedId::encode((int) $transaction->transaction_category_id),
            date: $date->format(DisplayDate::FORMAT),
            transactionDate: $date->toDateString(),
            amount: CurrencyFormatter::format((float) $transaction->amount, $currency, $lbpRate),
            amountInput: CurrencyHelper::formatAmountForEntry((float) $transaction->amount, $currency, $lbpRate),
        );
    }

    private static function periodLabel(Carbon $from, Carbon $to): string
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
