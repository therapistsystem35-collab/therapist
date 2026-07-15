<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Interface\Repositories;

use Carbon\Carbon;

interface ITherapistGrowthRepository
{
    public function countNewInRange(Carbon $from, Carbon $to): int;

    public function countTotal(): int;

    public function countActive(): int;

    public function countExpiringSoon(): int;

    /**
     * @return list<array{bucket_key: string, label: string, count: int}>
     */
    public function getGrowthBuckets(Carbon $from, Carbon $to, bool $groupByDay): array;
}
