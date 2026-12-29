<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Data;

/** Patient counts. */
final class AdminDashboardPatientStatsData extends Data
{
    public function __construct(
        public int|float $total,
        public int|float $active,
        public int|float $disabled,
        public int|float $open,
        public int|float $closed,
    ) {}
}
