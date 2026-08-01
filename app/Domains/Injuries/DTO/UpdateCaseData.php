<?php

declare(strict_types=1);

namespace App\Domains\Injuries\DTO;

final readonly class UpdateCaseData
{
    public function __construct(
        public ?string $title,
        public ?string $diagnose,
        public ?string $injuryType,
        public ?string $bodyArea,
        public ?string $severity,
        public ?string $cause,
        public ?string $injuryDate,
        public ?string $notes,
        public ?string $status,
        public ?string $endDate,
        public ?string $dischargeSummary,
    ) {}
}
