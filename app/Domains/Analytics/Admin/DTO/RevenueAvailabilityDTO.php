<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

final readonly class RevenueAvailabilityDTO
{
    public function __construct(
        public bool $hasSufficientData,
        public int $paidPaymentCount,
        public string $message,
    ) {}

    /**
     * @return array{has_sufficient_data: bool, paid_payment_count: int, message: string}
     */
    public function toArray(): array
    {
        return [
            'has_sufficient_data' => $this->hasSufficientData,
            'paid_payment_count' => $this->paidPaymentCount,
            'message' => $this->message,
        ];
    }
}
