<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Interface\Services\ITransactionService;

class DeleteTransactionAction
{
    public function __construct(
        private readonly ITransactionService $transactionService,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(int $id, int $therapistId): void
    {
        $this->transactionService->deleteTransaction($id, $therapistId);
    }
}
