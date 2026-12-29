<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Data;

/** The patient limit: the plan's, extra patients an admin added, and the sum. */
final class PatientCapacityData extends Data
{
    public function __construct(
        public ?int $base,
        public int $extra,
        public ?int $effective,
        public string $label,
    ) {}
}
