<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Dashboard;

use Spatie\LaravelData\Data;

/** The first scheduled visit at or after now, today. */
final class DashboardNextVisitData extends Data
{
    public function __construct(
        public string $time,
        public string $name,
    ) {}
}
