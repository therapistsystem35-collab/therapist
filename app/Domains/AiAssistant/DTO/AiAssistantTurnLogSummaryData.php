<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

final readonly class AiAssistantTurnLogSummaryData
{
    public function __construct(
        public int $totalTurns,
        public int $totalTokens,
        public int $uniqueSessions,
        public int $uniqueTherapists,
        public int $avgDurationMs,
    ) {}
}
