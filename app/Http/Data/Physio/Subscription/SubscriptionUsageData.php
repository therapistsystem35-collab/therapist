<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Data;

/** What the therapist uses of the plan. */
final class SubscriptionUsageData extends Data
{
    public function __construct(
        public PatientsUsageData $patients,
        public StorageUsageData $storage,
    ) {}
}
