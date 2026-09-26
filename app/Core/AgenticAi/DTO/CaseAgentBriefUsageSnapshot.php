<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class CaseAgentBriefUsageSnapshot
{
    public function __construct(
        public int $used,
        public int $limit,
        public int $remaining,
        public int $percent,
        public bool $enabled,
    ) {}
}
