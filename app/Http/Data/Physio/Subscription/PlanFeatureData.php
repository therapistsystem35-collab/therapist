<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Data;

/** A line of a plan card: ok, unavailable or highlight. */
final class PlanFeatureData extends Data
{
    public function __construct(
        public string $text,
        public string $tone,
    ) {}
}
