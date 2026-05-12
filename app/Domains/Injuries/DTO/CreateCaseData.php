<?php

declare(strict_types=1);

namespace App\Domains\Injuries\DTO;

final readonly class CreateCaseData
{
    public function __construct(
        public int $patientUserId,
        public int $therapistUserId,
        public string $title,
        public ?string $diagnose,
        public ?string $injuryType,
        public ?string $bodyArea,
        public ?string $severity,
        public ?string $cause,
        public ?string $injuryDate,
        public ?string $notes,
        public string $status = 'active',
    ) {}
}
