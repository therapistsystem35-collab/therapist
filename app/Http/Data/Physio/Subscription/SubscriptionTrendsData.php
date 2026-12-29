<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Data;

/** The usage charts of the last 30 days. */
final class SubscriptionTrendsData extends Data
{
    public function __construct(
        /** Y-m-d */
        public string $from,
        public string $to,
        public UsageTrendData $patients,
        public UsageTrendData $storage,
    ) {}
}
