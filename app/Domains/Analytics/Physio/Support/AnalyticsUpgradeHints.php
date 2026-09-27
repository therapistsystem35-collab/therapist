<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Support;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use Illuminate\Support\Collection;

/**
 * Which plan to name on a locked Analytics panel.
 *
 * The lock used to hard-code "Available on Basic plan", which is wrong the
 * moment a plan is renamed, a tier is added, or an admin grants the metric on
 * a different plan. The answer is now read from the live catalogue: the
 * cheapest active, purchasable plan that grants the thing. Null when no such
 * plan exists — the caller then says it is not included, without naming one.
 */
final class AnalyticsUpgradeHints
{
    /** @var Collection<int, SubscriptionPlan>|null */
    private ?Collection $plans = null;

    public function __construct(
        private readonly SubscriptionPlanRepository $planRepository,
    ) {}

    public function planGrantingMetric(string $metricKey): ?string
    {
        return $this->cheapest(static fn (SubscriptionPlan $plan): bool => $plan->hasAnalyticsMetric($metricKey));
    }

    public function planGrantingAnalyticsExports(): ?string
    {
        return $this->cheapest(static fn (SubscriptionPlan $plan): bool => $plan->analyticsExportsEnabled());
    }

    /**
     * @param  callable(SubscriptionPlan): bool  $grants
     */
    private function cheapest(callable $grants): ?string
    {
        $this->plans ??= $this->planRepository->listActivePaidByPrice();

        $name = $this->plans->first($grants)?->name;

        return filled($name) ? (string) $name : null;
    }
}
