<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Rehabilitation;

final readonly class CreateRehabilitationData
{
    public function __construct(
        public int $patientUserId,
        public string $condition,
        public ?string $treatmentType,
        public ?string $duration,
        public ?string $clinic,
        public ?string $notes,
    ) {}
}
