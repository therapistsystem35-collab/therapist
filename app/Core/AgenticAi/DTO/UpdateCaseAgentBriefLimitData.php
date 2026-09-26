<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class UpdateCaseAgentBriefLimitData
{
    public function __construct(
        public int $limitId,
        public int $requestLimit,
        public int $actorId,
    ) {}
}
