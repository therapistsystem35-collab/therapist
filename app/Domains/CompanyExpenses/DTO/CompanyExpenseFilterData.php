<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\DTO;

final readonly class CompanyExpenseFilterData
{
    public function __construct(
        public ?int $categoryId = null,
        public ?string $paidAtFrom = null,
        public ?string $paidAtTo = null,
    ) {}
}
