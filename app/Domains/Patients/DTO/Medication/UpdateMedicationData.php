<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Medication;

final readonly class UpdateMedicationData
{
    public function __construct(
        public string $medicationName,
        public ?string $dosage,
        public ?string $frequency,
        public ?string $startDate,
        public ?string $endDate,
    ) {}
}
