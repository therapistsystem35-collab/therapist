<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

readonly class UpdateTherapistCurrencyData
{
    public function __construct(
        public int $therapistUserId,
        public string $currency,
        public float $lbpRate,
    ) {}
}
