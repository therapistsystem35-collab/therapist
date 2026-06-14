<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\MedicalHistory;

final readonly class UpdateMedicalHistoryData
{
    public function __construct(
        public ?string $chronicDisease,
        public ?string $allergies,
        public ?string $since,
        public ?string $notes,
    ) {}
}
