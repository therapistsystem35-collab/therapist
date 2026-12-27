<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Data;

/** A pain mark on the body chart: position as a fraction of the picture, and how bad. */
final class PainPointData extends Data
{
    public function __construct(
        public float $x,
        public float $y,
        /** mild, moderate or severe */
        public string $severity,
    ) {}
}
