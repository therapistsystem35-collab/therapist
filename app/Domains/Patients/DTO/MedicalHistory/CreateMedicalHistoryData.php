<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\MedicalHistory;

final readonly class CreateMedicalHistoryData
{
    public function __construct(
        public int $patientUserId,
        public ?string $chronicDisease,
        public ?string $allergies,
        public ?string $since,
        public ?string $notes,
    ) {}
}
