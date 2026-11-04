<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

/**
 * What a backfill run found and did. In a dry run, `planned` is what an execute would insert.
 */
final readonly class ReminderMessageBackfillResult
{
    /**
     * @param  array<string, array<string, int>>  $planned  source (outbound, audit) => status => rows
     */
    public function __construct(
        public int $outboundSeen,
        public int $auditsSeen,
        public int $inserted,
        public int $skippedExisting,
        public int $skippedCovered,
        public array $planned,
    ) {}

    public function plannedTotal(): int
    {
        return array_sum(array_map('array_sum', $this->planned));
    }
}
