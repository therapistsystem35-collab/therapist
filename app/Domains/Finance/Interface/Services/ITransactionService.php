<?php

declare(strict_types=1);

namespace App\Domains\Finance\Interface\Services;

use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Finance\DTO\UpdateTransactionData;
use App\Domains\Finance\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

interface ITransactionService
{
    /**
     * `$therapistId` is the therapist's `users.id` (matches `transactions.therapist_id`).
     */
    public function listTransactions(
        int $therapistId,
        ?Carbon $from = null,
        ?Carbon $to = null,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator;

    public function countTransactions(int $therapistId, ?Carbon $from = null, ?Carbon $to = null): int;

    /**
     * Cached stat-grid totals only (Revenue / Expenses / Net Profit / margin).
     *
     * @return array{totalRevenue: float, totalExpenses: float, netProfit: float, marginPercent: float}
     */
    public function getCachedStatCardTotals(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return array{expenseBreakdown: list<array{category: string, total: float}>, series: list<array{label: string, income: float, expense: float}>}
     */
    public function getChartDataForPeriod(
        int $therapistId,
        Carbon $from,
        Carbon $to,
        string $bucket = 'day',
    ): array;

    public function getStatementForPeriod(
        int $therapistId,
        Carbon $from,
        Carbon $to,
        string $bucket = 'day',
    ): IncomeStatementData;

    /**
     * Sum Session Fees payments matched by auto-generated description for a session.
     *
     * @return array{total: float, count: int}
     */
    public function sumSessionPayments(
        int $therapistId,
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
        string $patientFullName,
        array $sessionDates,
    ): array;

    public function findTransactionById(int $id): ?Transaction;

    public function createTransaction(CreateTransactionData $data, int $therapistId): Transaction;

    public function updateTransaction(int $id, UpdateTransactionData $data, int $therapistId): Transaction;

    public function deleteTransaction(int $id, int $therapistId): void;
}
