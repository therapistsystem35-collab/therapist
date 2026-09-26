<?php

declare(strict_types=1);

namespace App\Domains\Finance\DTO;

readonly class RecordSessionPaymentData
{
    public function __construct(
        public int $patientId,
        public string $patientName,
        public string $sessionDate,
        public float $amount,
        public string $transactionDate,
        public int $therapistId,
    ) {}
}
