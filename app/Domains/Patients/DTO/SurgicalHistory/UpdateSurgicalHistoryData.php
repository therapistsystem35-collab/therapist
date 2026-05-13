<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\SurgicalHistory;

final readonly class UpdateSurgicalHistoryData
{
    public function __construct(
        public string $surgeryName,
        public ?string $surgeryDate,
        public ?string $hospital,
        public ?string $surgeon,
        public ?string $notes,
    ) {}
}
