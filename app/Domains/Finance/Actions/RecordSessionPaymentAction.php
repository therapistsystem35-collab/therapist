<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Core\Support\Exceptions\DuplicatePaymentMutationException;
use App\Core\Support\PaymentMutationDedupGuard;
use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\DTO\RecordSessionPaymentData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\SystemCategoryNotFoundException;
use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Models\Transaction;

class RecordSessionPaymentAction
{
    private const SESSION_FEES_CATEGORY = 'Session Fees';

    public function __construct(
        private readonly ITransactionCategoryService $categoryService,
        private readonly CreateTransactionAction $createTransactionAction,
        private readonly PaymentMutationDedupGuard $paymentMutationDedupGuard,
    ) {}

    public function execute(RecordSessionPaymentData $data): Transaction
    {
        $this->paymentMutationDedupGuard->guard(
            mutationType: 'session-payment',
            actorId: $data->therapistId,
            targetKey: hash('sha256', $data->patientName.'|'.$data->sessionDate.'|'.$data->transactionDate),
            amount: $data->amount,
        );

        $category = $this->categoryService->findSystemCategory(
            self::SESSION_FEES_CATEGORY,
            TransactionType::Income,
        );

        if ($category === null) {
            throw new SystemCategoryNotFoundException(self::SESSION_FEES_CATEGORY);
        }

        return $this->createTransactionAction->execute(
            new CreateTransactionData(
                transactionCategoryId: (int) $category->id,
                type: TransactionType::Income,
                description: sprintf(
                    'Session fee — %s — %s',
                    $data->patientName,
                    $data->sessionDate,
                ),
                amount: $data->amount,
                transactionDate: $data->transactionDate,
            ),
            $data->therapistId,
        );
    }
}
