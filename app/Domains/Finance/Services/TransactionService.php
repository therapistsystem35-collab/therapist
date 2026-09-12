<?php

declare(strict_types=1);

namespace App\Domains\Finance\Services;

use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Finance\DTO\UpdateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Repositories\ITransactionCategoryRepository;
use App\Domains\Finance\Interface\Repositories\ITransactionRepository;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Repositories\TransactionRepository;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Validation\ValidationException;

class TransactionService implements ITransactionService
{
    public function __construct(
        private readonly ITransactionRepository $transactionRepository,
        private readonly ITransactionCategoryRepository $categoryRepository,
    ) {}

    public function listTransactions(
        int $therapistId,
        ?Carbon $from = null,
        ?Carbon $to = null,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator {
        return $this->transactionRepository->listForTherapist($therapistId, $from, $to, $perPage, $cursor);
    }

    public function countTransactions(int $therapistId, ?Carbon $from = null, ?Carbon $to = null): int
    {
        return $this->transactionRepository->countForTherapistInPeriod($therapistId, $from, $to);
    }

    /**
     * Cached totals for the stat grid only (Revenue / Expenses / Net Profit).
     *
     * @return array{totalRevenue: float, totalExpenses: float, netProfit: float, marginPercent: float}
     */
    public function getCachedStatCardTotals(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->transactionRepository->cachedStatCardTotals($therapistId, $from, $to);
    }

    /**
     * @return array{expenseBreakdown: list<array{category: string, total: float}>, series: list<array{label: string, income: float, expense: float}>}
     */
    public function getChartDataForPeriod(
        int $therapistId,
        Carbon $from,
        Carbon $to,
        string $bucket = 'day',
    ): array {
        $breakdown = $this->transactionRepository
            ->expenseBreakdown($therapistId, $from, $to)
            ->values()
            ->all();

        return [
            'expenseBreakdown' => $this->rollupExpenseBreakdown($breakdown),
            'series'           => $this->transactionRepository
                ->seriesForRange($therapistId, $from, $to, $bucket)
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  list<array{category: string, total: float}>  $rows
     * @return list<array{category: string, total: float}>
     */
    private function rollupExpenseBreakdown(array $rows, int $topN = 4): array
    {
        if (count($rows) <= $topN) {
            return $rows;
        }

        $top        = array_slice($rows, 0, $topN);
        $otherTotal = array_sum(array_column(array_slice($rows, $topN), 'total'));

        if ($otherTotal > 0) {
            $top[] = ['category' => 'Other', 'total' => $otherTotal];
        }

        return $top;
    }

    public function getStatementForPeriod(
        int $therapistId,
        Carbon $from,
        Carbon $to,
        string $bucket = 'day',
    ): IncomeStatementData {
        $totals = $this->transactionRepository->statCardTotals($therapistId, $from, $to);
        $charts = $this->getChartDataForPeriod($therapistId, $from, $to, $bucket);

        return new IncomeStatementData(
            totalRevenue:     $totals['totalRevenue'],
            totalExpenses:    $totals['totalExpenses'],
            netProfit:        $totals['netProfit'],
            marginPercent:    $totals['marginPercent'],
            expenseBreakdown: $charts['expenseBreakdown'],
            series:           $charts['series'],
        );
    }

    /**
     * @return array{total: float, count: int}
     */
    public function sumSessionPayments(
        int $therapistId,
        string $patientFullName,
        string $sessionDate,
    ): array {
        $category = $this->categoryRepository->findSystemCategory(
            'Session Fees',
            TransactionType::Income,
        );

        if ($category === null) {
            return ['total' => 0.0, 'count' => 0];
        }

        return $this->transactionRepository->sumSessionPayments(
            $therapistId,
            (int) $category->id,
            $patientFullName,
            $sessionDate,
        );
    }

    /**
     * @param  list<string>  $sessionDates
     * @return array<string, bool>
     */
    public function sessionPaymentPaidFlagsByDates(
        int $therapistId,
        string $patientFullName,
        array $sessionDates,
    ): array {
        if ($sessionDates === []) {
            return [];
        }

        $category = $this->categoryRepository->findSystemCategory(
            'Session Fees',
            TransactionType::Income,
        );

        if ($category === null) {
            return array_fill_keys($sessionDates, false);
        }

        return $this->transactionRepository->sessionPaymentPaidFlagsByDates(
            $therapistId,
            (int) $category->id,
            $patientFullName,
            $sessionDates,
        );
    }

    public function findTransactionById(int $id): ?Transaction
    {
        return $this->transactionRepository->findById($id);
    }

    public function createTransaction(CreateTransactionData $data, int $therapistId): Transaction
    {
        $this->validateAmount($data->amount);
        $this->validateCategoryOwnershipAndType($data->transactionCategoryId, $data->type, $therapistId);

        $transaction = $this->transactionRepository->create([
            'therapist_id'            => $therapistId,
            'transaction_category_id' => $data->transactionCategoryId,
            'type'                    => $data->type->value,
            'description'             => $data->description,
            'amount'                  => $data->amount,
            'transaction_date'        => $data->transactionDate,
        ]);

        TransactionRepository::bustStatCardCache($therapistId);

        return $transaction;
    }

    public function updateTransaction(int $id, UpdateTransactionData $data, int $therapistId): Transaction
    {
        $transaction = Transaction::findOrFail($id);

        if ($transaction->therapist_id !== $therapistId) {
            throw new AuthorizationException('You do not own this transaction.');
        }

        $this->validateAmount($data->amount);
        $this->validateCategoryOwnershipAndType($data->transactionCategoryId, $data->type, $therapistId);

        $updated = $this->transactionRepository->update($transaction, [
            'transaction_category_id' => $data->transactionCategoryId,
            'type'                    => $data->type->value,
            'description'             => $data->description,
            'amount'                  => $data->amount,
            'transaction_date'        => $data->transactionDate,
        ]);

        TransactionRepository::bustStatCardCache($therapistId);

        return $updated;
    }

    public function deleteTransaction(int $id, int $therapistId): void
    {
        $transaction = Transaction::findOrFail($id);

        if ($transaction->therapist_id !== $therapistId) {
            throw new AuthorizationException('You do not own this transaction.');
        }

        $this->transactionRepository->delete($transaction);

        TransactionRepository::bustStatCardCache($therapistId);
    }

    private function validateAmount(float $amount): void
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Amount must be greater than zero.',
            ]);
        }
    }

    private function validateCategoryOwnershipAndType(int $categoryId, TransactionType $type, int $therapistId): void
    {
        $category = \App\Domains\Finance\Models\TransactionCategory::find($categoryId);

        if ($category === null) {
            throw ValidationException::withMessages([
                'transaction_category_id' => 'The selected category does not exist.',
            ]);
        }

        // Must be a system default (therapist_id = null) or belong to this therapist
        if ($category->therapist_id !== null && $category->therapist_id !== $therapistId) {
            throw ValidationException::withMessages([
                'transaction_category_id' => 'The selected category is not available to you.',
            ]);
        }

        // Category type must match the transaction type
        if ($category->type !== $type) {
            throw ValidationException::withMessages([
                'transaction_category_id' => 'The selected category type does not match the transaction type.',
            ]);
        }
    }
}
