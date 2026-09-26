<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Events;

use Illuminate\Foundation\Events\Dispatchable;

final readonly class CaseAgentBriefLimitUpdated
{
    use Dispatchable;

    public function __construct(
        public int $limitId,
        public int $therapistUserId,
        public int $requestLimit,
        public string $status,
        public int $actorId,
    ) {}
}
