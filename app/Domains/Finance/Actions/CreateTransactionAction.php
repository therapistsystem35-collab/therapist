<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Models\Transaction;

class CreateTransactionAction
{
    public function __construct(
        private readonly ITransactionService $transactionService,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(CreateTransactionData $data, int $therapistId): Transaction
    {
        return $this->transactionService->createTransaction($data, $therapistId);
    }
}
