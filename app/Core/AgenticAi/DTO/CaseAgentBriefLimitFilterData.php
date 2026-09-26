<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;

final readonly class CaseAgentBriefLimitFilterData
{
    public function __construct(
        public ?string $search = null,
        public ?CaseAgentBriefLimitStatus $status = null,
    ) {}
}
