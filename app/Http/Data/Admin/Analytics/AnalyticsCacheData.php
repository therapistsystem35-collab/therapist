<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Analytics;

use Spatie\LaravelData\Data;

/** How long the analytics figures are cached, and the line that says so. */
final class AnalyticsCacheData extends Data
{
    public function __construct(
        public int $seconds,
        public string $label,
    ) {}
}
