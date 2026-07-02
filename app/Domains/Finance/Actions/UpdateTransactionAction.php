<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\DTO\UpdateTransactionData;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Models\Transaction;

class UpdateTransactionAction
{
    public function __construct(
        private readonly ITransactionService $transactionService,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(int $id, UpdateTransactionData $data, int $therapistId): Transaction
    {
        return $this->transactionService->updateTransaction($id, $data, $therapistId);
    }
}
