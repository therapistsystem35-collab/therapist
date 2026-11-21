<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class SubscriptionPlanUpdated
{
    use Dispatchable;

    /**
     * The features are kept apart from the audit snapshots, so listeners can tell what the plan
     * grants changed without the audit row changing shape. Null when the dispatcher did not say.
     *
     * @param  array<string, mixed>  $previousAttributes
     * @param  array<string, mixed>  $currentAttributes
     * @param  array<string, mixed>|null  $previousFeatures
     * @param  array<string, mixed>|null  $currentFeatures
     */
    public function __construct(
        public int $subscriptionPlanId,
        public array $previousAttributes,
        public array $currentAttributes,
        public ?array $previousFeatures = null,
        public ?array $currentFeatures = null,
    ) {}
}
