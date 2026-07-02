<?php

declare(strict_types=1);

namespace App\Domains\Finance\Interface\Repositories;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

interface ITransactionRepository
{
    /**
     * `$therapistId` is the therapist's `users.id` (matches `transactions.therapist_id`).
     */
    public function listForTherapist(
        int $therapistId,
        Carbon $from,
        Carbon $to,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator;

    public function countForTherapistInPeriod(int $therapistId, Carbon $from, Carbon $to): int;

    /**
     * Uncached totals for stat cards (PDF export and cache callback).
     *
     * @return array{totalRevenue: float, totalExpenses: float, netProfit: float, marginPercent: float}
     */
    public function statCardTotals(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * Cached totals for the Income Statement stat grid only.
     *
     * @return array{totalRevenue: float, totalExpenses: float, netProfit: float, marginPercent: float}
     */
    public function cachedStatCardTotals(int $therapistId, Carbon $from, Carbon $to): array;

    public static function bustStatCardCache(int $therapistId): void;

    public function sumByType(int $therapistId, Carbon $from, Carbon $to, TransactionType $type): float;

    public function expenseBreakdown(int $therapistId, Carbon $from, Carbon $to): Collection;

    public function seriesForRange(int $therapistId, Carbon $from, Carbon $to, string $bucket): Collection;

    public function create(array $data): Transaction;

    public function update(Transaction $transaction, array $data): Transaction;

    public function delete(Transaction $transaction): void;
}
