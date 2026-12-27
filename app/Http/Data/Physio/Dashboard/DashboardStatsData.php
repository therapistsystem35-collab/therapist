<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Dashboard;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The counts at the top of the physio home. */
#[MapName(SnakeCaseMapper::class)]
final class DashboardStatsData extends Data
{
    public function __construct(
        public int $today,
        public int $remainingWeek,
        public int $openCases,
    ) {}
}
