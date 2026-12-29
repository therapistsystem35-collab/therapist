<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Therapists per plan state. */
#[MapName(SnakeCaseMapper::class)]
final class AdminDashboardTherapistStatsStatesData extends Data
{
    public function __construct(
        public int|float $active,
        public int|float $expiring,
        public int|float $grace,
        public int|float $readOnly,
        public int|float $cancelled,
    ) {}
}
