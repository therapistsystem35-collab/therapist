<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class LoadCaseAgentContextData
{
    public function __construct(
        public int $patientId,
        public int $caseId,
        public int $actingTherapistId,
    ) {}
}
