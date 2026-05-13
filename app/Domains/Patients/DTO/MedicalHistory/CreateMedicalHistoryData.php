<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\MedicalHistory;

final readonly class CreateMedicalHistoryData
{
    public function __construct(
        public int $patientUserId,
        public ?string $chronicDisease,
        public ?string $allergies,
        public ?string $familyHistory,
        public ?string $smokingStatus,
        public ?string $alchoholUse,
        public ?string $bloodType,
        public ?string $notes,
    ) {}
}
