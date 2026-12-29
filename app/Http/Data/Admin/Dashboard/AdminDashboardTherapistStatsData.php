<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Therapist counts. */
#[MapName(SnakeCaseMapper::class)]
final class AdminDashboardTherapistStatsData extends Data
{
    public function __construct(
        public int|float $total,
        public int|float $active,
        public int|float $expiringSoon,
        public AdminDashboardTherapistStatsStatesData $states,
    ) {}
}
