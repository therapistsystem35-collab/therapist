<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Actions;

use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsSnapshotRepository;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions;
use Carbon\CarbonImmutable;

final class CaptureAdminAnalyticsDailySnapshotAction
{
    public function __construct(
        private readonly IAdminAnalyticsSnapshotRepository $snapshots,
    ) {}

    /**
     * Captures one Beirut day (default: yesterday). With $eventsOnly only the
     * recomputable event columns are written (used by the backfill).
     * With $dryRun nothing is written and the row count is returned.
     */
    public function execute(?CarbonImmutable $date = null, bool $eventsOnly = false, bool $dryRun = false): int
    {
        $snapshotDate = ($date ?? CarbonImmutable::now(AdminAnalyticsDefinitions::PLATFORM_TIMEZONE)->subDay())
            ->setTimezone(AdminAnalyticsDefinitions::PLATFORM_TIMEZONE)
            ->startOfDay();

        $rows = $this->snapshots->buildRows($snapshotDate, $eventsOnly);

        if ($dryRun) {
            return count($rows);
        }

        return $this->snapshots->upsert($rows, $eventsOnly);
    }
}
