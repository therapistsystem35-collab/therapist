<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class CreateCaseAgentBriefLimitData
{
    public function __construct(
        public int $therapistUserId,
        public int $requestLimit,
        public int $actorId,
    ) {}
}
