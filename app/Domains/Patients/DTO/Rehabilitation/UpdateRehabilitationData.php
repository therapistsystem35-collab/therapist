<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Rehabilitation;

final readonly class UpdateRehabilitationData
{
    public function __construct(
        public string $condition,
        public ?string $treatmentType,
        public ?string $duration,
        public ?string $clinic,
        public ?string $notes,
    ) {}
}
