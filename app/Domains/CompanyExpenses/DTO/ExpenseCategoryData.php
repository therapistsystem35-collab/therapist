<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\DTO;

final readonly class ExpenseCategoryData
{
    public function __construct(
        public string $name,
        public ?bool $isActive = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $isActive = $data['is_active'] ?? null;

        return new self(
            name: trim((string) ($data['name'] ?? '')),
            isActive: $isActive === null ? null : filter_var($isActive, FILTER_VALIDATE_BOOLEAN),
        );
    }
}
