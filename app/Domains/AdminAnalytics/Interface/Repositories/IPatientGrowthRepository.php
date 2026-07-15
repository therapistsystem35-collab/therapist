<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Interface\Repositories;

use Carbon\Carbon;

interface IPatientGrowthRepository
{
    public function countNewInRange(Carbon $from, Carbon $to): int;

    public function countTotal(): int;

    /**
     * @return list<array{bucket_key: string, label: string, count: int}>
     */
    public function getGrowthBuckets(Carbon $from, Carbon $to, bool $groupByDay): array;
}
