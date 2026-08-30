<?php

declare(strict_types=1);

namespace App\Domains\Sessions\DTO;

final class CreateSessionData
{
    public function __construct(
        public readonly int $injuryId,
        public readonly int $therapistId,
        public readonly string $sessionDate,
        public readonly ?int $durationMinutes,
        public readonly ?int $painLevelBefore,
        public readonly ?int $painLevelAfter,
        public readonly ?string $progressionEvaluation,
        public readonly ?string $notes,
        public readonly ?string $feedback = null,
        public readonly ?string $treatment = null,
    ) {}
}
