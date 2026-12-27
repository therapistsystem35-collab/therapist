<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use Spatie\LaravelData\Data;

/** One slice of the requests-by-label donut. */
final class AiUsageSliceData extends Data
{
    public function __construct(
        public string $label,
        public int $value,
        public string $color,
    ) {}
}
