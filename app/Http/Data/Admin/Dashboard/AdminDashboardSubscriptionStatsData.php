<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Subscription counts. */
#[MapName(SnakeCaseMapper::class)]
final class AdminDashboardSubscriptionStatsData extends Data
{
    public function __construct(
        public int|float $activeCount,
        public int|float $expiringSevenDays,
    ) {}
}
