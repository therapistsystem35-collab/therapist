<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

final readonly class DailyBriefingFollowUpRow
{
    public function __construct(
        public string $patientName,
        public string $caseTitle,
        public ?int $daysSinceLastSession,
        public int $patientId = 0,
        public int $caseId = 0,
    ) {}
}
