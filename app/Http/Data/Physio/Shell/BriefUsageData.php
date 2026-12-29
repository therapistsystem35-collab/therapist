<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Shell;

use App\Core\AgenticAi\DTO\CaseAgentBriefUsageSnapshot;
use Spatie\LaravelData\Data;

/** The therapist's AI case brief quota this month. */
final class BriefUsageData extends Data
{
    public function __construct(
        public bool $enabled,
        public int $used,
        public int $limit,
        public int $percent,
    ) {}

    public static function forSnapshot(CaseAgentBriefUsageSnapshot $snapshot): self
    {
        return new self(
            enabled: $snapshot->enabled,
            used: $snapshot->used,
            limit: $snapshot->limit,
            percent: $snapshot->percent,
        );
    }
}
