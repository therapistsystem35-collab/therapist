<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use Illuminate\Support\Collection;

/**
 * Which plan to name on a locked plan feature outside Analytics (AnalyticsUpgradeHints covers the
 * analytics panels the same way): the cheapest active, purchasable plan that grants it, read from
 * the live catalogue. Null when no such plan exists; the caller then must not name a plan.
 */
final class FeatureUpgradeHints
{
    /** @var Collection<int, SubscriptionPlan>|null */
    private ?Collection $plans = null;

    public function __construct(
        private readonly SubscriptionPlanRepository $planRepository,
    ) {}

    /** The plan that unlocks automation_enabled: WhatsApp appointment reminders. */
    public function planGrantingReminders(): ?string
    {
        return $this->cheapest(static fn (SubscriptionPlan $plan): bool => $plan->hasAutomation());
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
