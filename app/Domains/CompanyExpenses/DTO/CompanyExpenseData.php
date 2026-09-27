<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\DTO;

final readonly class CompanyExpenseData
{
    public function __construct(
        public int $expenseCategoryId,
        public string $payee,
        public ?string $description,
        public float $amount,
        public string $paidAt,
    ) {}
}
