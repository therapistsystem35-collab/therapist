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
        ?Carbon $from = null,
        ?Carbon $to = null,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator;

    public function countForTherapistInPeriod(int $therapistId, ?Carbon $from = null, ?Carbon $to = null): int;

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

    /**
     * Sum Session Fees transactions linked by auto-generated description prefix.
     *
     * @return array{total: float, count: int}
     */
    public function sumSessionPayments(
        int $therapistId,
        int $sessionFeesCategoryId,
        string $patientFullName,
        string $sessionDate,
    ): array;

    /**
     * Batch check whether each given session date has paid session fee transactions.
     *
     * @param  list<string>  $sessionDates
     * @return array<string, bool>
     */
    public function sessionPaymentPaidFlagsByDates(
        int $therapistId,
        int $sessionFeesCategoryId,
        string $patientFullName,
        array $sessionDates,
    ): array;

    public function findById(int $id): ?Transaction;

    public function create(array $data): Transaction;

    public function update(Transaction $transaction, array $data): Transaction;

    public function delete(Transaction $transaction): void;
}
