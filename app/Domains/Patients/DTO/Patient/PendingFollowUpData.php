<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

use Carbon\CarbonImmutable;

final readonly class PendingFollowUpData
{
    public function __construct(
        public int $patientId,
        public string $patientName,
        public string $patientInitials,
        public int $caseId,
        public string $caseTitle,
        public ?CarbonImmutable $lastSessionDate,
        public ?int $daysSinceLastSession,
    ) {}
}
