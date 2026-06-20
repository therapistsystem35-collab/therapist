<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO;

final readonly class GuardianResolutionData
{
    public function __construct(
        public int $userId,
        public bool $wasExisting,
        public ?string $existingFullName,
    ) {}
}
