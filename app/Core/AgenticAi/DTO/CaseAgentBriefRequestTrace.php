<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class CaseAgentBriefRequestTrace
{
    public function __construct(
        public int $briefId,
        public int $injuryId,
        public int $patientId,
        public int $therapistId,
        public string $label,
    ) {}
}
