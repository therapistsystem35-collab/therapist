<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

use Carbon\CarbonImmutable;

/**
 * What one outbound_messages backfill pass found and did. In a dry run, `planned` is what an
 * execute would insert.
 */
final readonly class WhatsAppLogBackfillResult
{
    /**
     * @param  array<string, int>  $seen  source => rows read
     * @param  array<string, array<string, int>>  $planned  source => status => rows
     * @param  array<string, int>  $covered  source => rows already in the log
     */
    public function __construct(
        public ?CarbonImmutable $metaCutover,
        public array $seen,
        public array $planned,
        public array $covered,
        public int $inserted,
        public int $skippedExisting,
        public int $skippedTwilio,
        public int $orphanEvents,
    ) {}

    public function plannedTotal(): int
    {
        return array_sum(array_map('array_sum', $this->planned));
    }
}
