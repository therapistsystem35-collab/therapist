<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Actions;

use App\Domains\Analytics\Admin\Interface\Repositories\IUserActivityHoursRepository;
use Carbon\CarbonImmutable;

/**
 * Keeps 13 months of the hourly activity behind the admin "when therapists use TheraLink" heatmap: a full
 * year back from any day, plus a month to spare. Older rows go. The daily activity table is kept whole
 * (one small row per user and day), and audit logs are never pruned here.
 */
final class PruneUserActivityHoursAction
{
    public const int KEEP_MONTHS = 13;

    public function __construct(
        private readonly IUserActivityHoursRepository $repository,
    ) {}

    /** @return int rows deleted */
    public function execute(?CarbonImmutable $now = null): int
    {
        $cutoff = ($now ?? CarbonImmutable::now())->subMonthsNoOverflow(self::KEEP_MONTHS)->startOfDay();

        return $this->repository->deleteBefore($cutoff->toDateString());
    }
}
