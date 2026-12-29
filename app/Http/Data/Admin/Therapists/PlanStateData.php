<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use Spatie\LaravelData\Data;

/** Where the therapist's term stands (SubscriptionPlanState::of): active, expiring, grace, read_only or cancelled, and the days. */
final class PlanStateData extends Data
{
    public function __construct(
        public string $state,
        public ?int $days,
    ) {}
}
