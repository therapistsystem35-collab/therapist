<?php

declare(strict_types=1);

namespace App\Domains\Finance\Repositories;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Repositories\ITransactionRepository;
use App\Domains\Finance\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TransactionRepository implements ITransactionRepository
{
    public const STAT_CARD_TTL_SECONDS = 60;

    public static function statCardCacheVersionKey(int $therapistId): string
    {
        return "finance:stat-cards:version:{$therapistId}";
    }

    public static function statCardCacheKey(int $therapistId, Carbon $from, Carbon $to): string
    {
        $version = (int) Cache::get(self::statCardCacheVersionKey($therapistId), 0);

        return 'finance:stat-cards:'.$therapistId.':v'.$version.':'.$from->toDateString().':'.$to->toDateString();
    }

    public static function bustStatCardCache(int $therapistId): void
    {
        if (! Cache::has(self::statCardCacheVersionKey($therapistId))) {
            Cache::put(self::statCardCacheVersionKey($therapistId), 0);
        }

        Cache::increment(self::statCardCacheVersionKey($therapistId));
    }
    public function listForTherapist(
        int $therapistId,
        ?Carbon $from = null,
        ?Carbon $to = null,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator {
        $query = Transaction::query()
            ->with('category')
            ->where('therapist_id', $therapistId);

        if ($from !== null && $to !== null) {
            $query->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()]);
        }

        return $query
            ->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc')
            ->cursorPaginate($perPage, ['*'], 'cursor', $cursor);
    }

    public function countForTherapistInPeriod(int $therapistId, ?Carbon $from = null, ?Carbon $to = null): int
    {
        $query = Transaction::query()
            ->where('therapist_id', $therapistId);

        if ($from !== null && $to !== null) {
            $query->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()]);
        }

        return $query->count();
    }

    /**
     * @return array{totalRevenue: float, totalExpenses: float, netProfit: float, marginPercent: float}
     */
    public function statCardTotals(int $therapistId, Carbon $from, Carbon $to): array
    {
        $totalRevenue  = $this->sumByType($therapistId, $from, $to, TransactionType::Income);
        $totalExpenses = $this->sumByType($therapistId, $from, $to, TransactionType::Expense);
        $netProfit     = $totalRevenue - $totalExpenses;
        $marginPercent = $totalRevenue > 0
            ? round(($netProfit / $totalRevenue) * 100, 1)
            : 0.0;

        return [
            'totalRevenue'  => $totalRevenue,
            'totalExpenses' => $totalExpenses,
            'netProfit'     => $netProfit,
            'marginPercent' => $marginPercent,
        ];
    }

    /**
     * @return array{totalRevenue: float, totalExpenses: float, netProfit: float, marginPercent: float}
     */
    public function cachedStatCardTotals(int $therapistId, Carbon $from, Carbon $to): array
    {
        return Cache::remember(
            self::statCardCacheKey($therapistId, $from, $to),
            self::STAT_CARD_TTL_SECONDS,
            fn (): array => $this->statCardTotals($therapistId, $from, $to),
        );
    }

    public function sumByType(int $therapistId, Carbon $from, Carbon $to, TransactionType $type): float
    {
        $sum = Transaction::query()
            ->where('therapist_id', $therapistId)
            ->where('type', $type->value)
            ->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount');

        return (float) $sum;
    }

    public function expenseBreakdown(int $therapistId, Carbon $from, Carbon $to): Collection
    {
        return Transaction::query()
            ->select([
                'transaction_categories.name AS category_name',
                DB::raw('SUM(transactions.amount) AS total'),
            ])
            ->join('transaction_categories', 'transactions.transaction_category_id', '=', 'transaction_categories.id')
            ->where('transactions.therapist_id', $therapistId)
            ->where('transactions.type', TransactionType::Expense->value)
            ->whereBetween('transactions.transaction_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('transaction_categories.id', 'transaction_categories.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'category' => (string) $row->category_name,
                'total'    => (float) $row->total,
            ]);
    }

    public function seriesForRange(int $therapistId, Carbon $from, Carbon $to, string $bucket): Collection
    {
        $dbRows = $this->fetchSeriesRows($therapistId, $from, $to, $bucket);

        $indexed = [];
        foreach ($dbRows as $row) {
            $key = Carbon::parse((string) $row->period_bucket)->toDateString();
            $indexed[$key] = [
                'income'  => (float) $row->income_total,
                'expense' => (float) $row->expense_total,
            ];
        }

        return collect($this->fillSeries($from, $to, $bucket, $indexed));
    }

    /**
     * @return array{total: float, count: int}
     */
    public function sumSessionPayments(
        int $therapistId,
        int $sessionFeesCategoryId,
        string $patientFullName,
        string $sessionDate,
    ): array {
        $escapedName = str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $patientFullName,
        );
        $pattern = 'Session fee — '.$escapedName.' — '.$sessionDate.'%';

        $row = Transaction::query()
            ->where('therapist_id', $therapistId)
            ->where('transaction_category_id', $sessionFeesCategoryId)
            ->whereRaw("description LIKE ? ESCAPE '\\'", [$pattern])
            ->selectRaw('COALESCE(SUM(amount), 0) AS total, COUNT(*) AS aggregate_count')
            ->first();

        return [
            'total' => (float) ($row?->total ?? 0),
            'count' => (int) ($row?->aggregate_count ?? 0),
        ];
    }

    /**
     * @param  list<string>  $sessionDates
     * @return array<string, bool>
     */
    public function sessionPaymentPaidFlagsByDates(
        int $therapistId,
        int $sessionFeesCategoryId,
        string $patientFullName,
        array $sessionDates,
    ): array {
        if ($sessionDates === []) {
            return [];
        }

        $escapedName = str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $patientFullName,
        );
        $prefix = 'Session fee — '.$escapedName.' — ';

        $descriptions = Transaction::query()
            ->where('therapist_id', $therapistId)
            ->where('transaction_category_id', $sessionFeesCategoryId)
            ->whereRaw("description LIKE ? ESCAPE '\\'", [$prefix.'%'])
            ->pluck('description');

        $paidByDate = array_fill_keys($sessionDates, false);

        foreach ($sessionDates as $date) {
            $expected = $prefix.$date;
            foreach ($descriptions as $desc) {
                if (str_starts_with((string) $desc, $expected)) {
                    $paidByDate[$date] = true;
                    break;
                }
            }
        }

        return $paidByDate;
    }

    public function findById(int $id): ?Transaction
    {
        return Transaction::query()->find($id);
    }

    public function create(array $data): Transaction
    {
        return Transaction::create($data);
    }

    public function update(Transaction $transaction, array $data): Transaction
    {
        $transaction->update($data);

        return $transaction->fresh() ?? $transaction;
    }

    public function delete(Transaction $transaction): void
    {
        $transaction->delete();
    }

    private function fetchSeriesRows(int $therapistId, Carbon $from, Carbon $to, string $bucket): Collection
    {
        $bucketExpr = $this->resolveSeriesBucketExpression($bucket);

        return Transaction::query()
            ->select([
                DB::raw("{$bucketExpr} AS period_bucket"),
                DB::raw("SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) AS income_total"),
                DB::raw("SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) AS expense_total"),
            ])
            ->where('therapist_id', $therapistId)
            ->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('period_bucket')
            ->orderBy('period_bucket')
            ->get();
    }

    /**
     * @param  array<string, array{income: float, expense: float}>  $indexed
     * @return list<array{label: string, income: float, expense: float}>
     */
    private function fillSeries(Carbon $from, Carbon $to, string $bucket, array $indexed): array
    {
        if ($bucket === 'day') {
            return $this->fillDailySeries($from, $to, $indexed);
        }

        if ($bucket === 'week') {
            return $this->fillWeeklySeries($from, $to, $indexed);
        }

        return $this->fillMonthlySeries($from, $to, $indexed);
    }

    /**
     * @param  array<string, array{income: float, expense: float}>  $indexed
     * @return list<array{label: string, income: float, expense: float}>
     */
    private function fillDailySeries(Carbon $from, Carbon $to, array $indexed): array
    {
        $result  = [];
        $current = $from->copy()->startOfDay();
        $end     = $to->copy()->startOfDay();

        while ($current->lte($end)) {
            $key      = $current->toDateString();
            $result[] = [
                'label'   => $current->format('M d'),
                'income'  => $indexed[$key]['income'] ?? 0.0,
                'expense' => $indexed[$key]['expense'] ?? 0.0,
            ];
            $current->addDay();
        }

        return $result;
    }

    /**
     * @param  array<string, array{income: float, expense: float}>  $indexed
     * @return list<array{label: string, income: float, expense: float}>
     */
    private function fillWeeklySeries(Carbon $from, Carbon $to, array $indexed): array
    {
        $result  = [];
        $current = $from->copy()->startOfWeek(Carbon::MONDAY);
        $end     = $to->copy()->endOfDay();
        $weekNum = 1;

        while ($current->lte($end)) {
            $weekEnd = $current->copy()->endOfWeek(Carbon::SUNDAY);

            // Include week only if it overlaps with the selected range
            if ($weekEnd->gte($from) && $current->lte($to)) {
                $key      = $current->toDateString();
                $result[] = [
                    'label'   => 'Week '.$weekNum,
                    'income'  => $indexed[$key]['income'] ?? 0.0,
                    'expense' => $indexed[$key]['expense'] ?? 0.0,
                ];
                $weekNum++;
            }

            $current->addWeek();
        }

        return $result;
    }

    /**
     * @param  array<string, array{income: float, expense: float}>  $indexed
     * @return list<array{label: string, income: float, expense: float}>
     */
    private function fillMonthlySeries(Carbon $from, Carbon $to, array $indexed): array
    {
        $result  = [];
        $current = $from->copy()->startOfMonth();
        $end     = $to->copy()->startOfMonth();

        while ($current->lte($end)) {
            $key      = $current->toDateString();
            $result[] = [
                'label'   => $current->format('M'),
                'income'  => $indexed[$key]['income'] ?? 0.0,
                'expense' => $indexed[$key]['expense'] ?? 0.0,
            ];
            $current->addMonth();
        }

        return $result;
    }

    private function resolveSeriesBucketExpression(string $bucket): string
    {
        return match ($bucket) {
            'day' => 'transaction_date::date',
            'week' => "DATE_TRUNC('week', transaction_date)",
            'month' => "DATE_TRUNC('month', transaction_date)",
            default => throw new \InvalidArgumentException("Invalid transaction series bucket: {$bucket}"),
        };
    }
}
