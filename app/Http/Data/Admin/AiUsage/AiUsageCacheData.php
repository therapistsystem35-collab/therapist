<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use Spatie\LaravelData\Data;

/** How long the metrics are cached, and the line that says so. */
final class AiUsageCacheData extends Data
{
    public function __construct(
        public int $seconds,
        public string $label,
    ) {}
}
