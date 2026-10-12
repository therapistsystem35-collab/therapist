<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Carbon\CarbonImmutable;

interface IAdminAnalyticsSnapshotRepository
{
    /**
     * One row per therapist for the Beirut day of $date. State columns are
     * evaluated at the end of that day. With $eventsOnly, state is skipped
     * (history cannot be reconstructed) and the row is marked state_captured = false.
     *
     * @return list<array<string, mixed>>
     */
    public function buildRows(CarbonImmutable $date, bool $eventsOnly = false): array;

    /** @param  list<array<string, mixed>>  $rows */
    public function upsert(array $rows, bool $eventsOnly = false): int;

    /**
     * Sum of state flags on one day, or null when no state was captured that day.
     *
     * @return array<string, int>|null
     */
    public function stateTotalsOn(string $date, AnalyticsPeriod $period): ?array;

    /**
     * State sums per captured day inside the period.
     *
     * @return array<string, array<string, int>> date => totals
     */
    public function stateSeries(AnalyticsPeriod $period): array;
}
