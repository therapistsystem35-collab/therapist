<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\AgenticAi\DTO\CaseAgentBriefUsageSnapshot;
use Spatie\LaravelData\Data;

/** The therapist's AI case brief quota this month, on the case page and the brief sheet. */
final class CaseBriefUsageData extends Data
{
    public function __construct(
        public int $used,
        public int $limit,
        public int $remaining,
        public int $percent,
        public bool $enabled,
    ) {}

    public static function forSnapshot(CaseAgentBriefUsageSnapshot $usage): self
    {
        return new self(
            used: $usage->used,
            limit: $usage->limit,
            remaining: $usage->remaining,
            percent: $usage->percent,
            enabled: $usage->enabled,
        );
    }
}
