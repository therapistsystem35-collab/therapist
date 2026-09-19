<?php

declare(strict_types=1);

namespace App\Domains\Finance\DTO;

use App\Domains\Finance\Enums\TransactionType;

readonly class CreateTransactionData
{
    public function __construct(
        public int $transactionCategoryId,
        public TransactionType $type,
        public ?string $description,
        public float $amount,
        public string $transactionDate,
        public ?int $patientId = null,
        public ?string $sessionDate = null,
    ) {}
}
