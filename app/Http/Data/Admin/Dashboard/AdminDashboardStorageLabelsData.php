<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Data;

/** Storage used by all therapists, and the average. */
final class AdminDashboardStorageLabelsData extends Data
{
    public function __construct(
        public string $total,
        public string $average,
    ) {}
}
