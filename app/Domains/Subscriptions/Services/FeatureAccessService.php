<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use Illuminate\Support\Facades\Cache;

final class FeatureAccessService
{
    public const PLAN_FEATURES_TTL_SECONDS = AnalyticsRepository::ANALYTICS_TTL_SECONDS;

    /**
     * @var array<int, Subscription|null>
     */
    private array $resolvedSubscriptions = [];

    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
    ) {}

    public static function planFeaturesCacheKey(int $planId): string
    {
        return "plan_features:{$planId}";
    }

    public static function bustPlanFeaturesCache(int $planId): void
    {
        Cache::forget(self::planFeaturesCacheKey($planId));
    }

    public function hasAutomation(int $therapistUserId): bool
    {
        return $this->resolveCatalogPlan($therapistUserId)?->hasAutomation() ?? false;
    }

    /**
     * Warm the per-request subscription memo so fan-out callers avoid N+1 lookups.
     *
     * @param  list<int>  $therapistUserIds
     */
    public function preloadSubscriptions(array $therapistUserIds): void
    {
        $missing = [];

        foreach ($therapistUserIds as $therapistUserId) {
            $id = (int) $therapistUserId;

            if ($id <= 0 || array_key_exists($id, $this->resolvedSubscriptions)) {
                continue;
            }

            $missing[] = $id;
        }

        if ($missing === []) {
            return;
        }

        $subscriptions = $this->subscriptionRepository
            ->findLatestPlanSubscriptionsForTherapists($missing);

        foreach ($missing as $id) {
            $this->resolvedSubscriptions[$id] = $subscriptions->get($id);
        }
    }

    public function analyticsExportsEnabled(int $therapistUserId): bool
    {
        return $this->resolveCatalogPlan($therapistUserId)?->analyticsExportsEnabled() ?? false;
    }

    /**
     * Allows when no catalogue plan resolves — the opposite of every other
     * gate here, deliberately. Therapists on manual plan_json extensions had
     * these exports ungated before this key existed; default-deny would
     * silently take them away.
     */
    public function documentExportsEnabled(int $therapistUserId): bool
    {
        return $this->resolveCatalogPlan($therapistUserId)?->documentExportsEnabled() ?? true;
    }

    /** Default-deny like automation: no resolvable catalog plan, no online booking. */
    public function onlineBookingEnabled(int $therapistUserId): bool
    {
        return $this->resolveCatalogPlan($therapistUserId)?->onlineBookingEnabled() ?? false;
    }

    public function hasAnalyticsMetric(int $therapistUserId, string $key): bool
    {
        return $this->resolveCatalogPlan($therapistUserId)?->hasAnalyticsMetric($key) ?? false;
    }

    private function resolveCatalogPlan(int $therapistUserId): ?SubscriptionPlan
    {
        $subscription = $this->resolveSubscription($therapistUserId);

        // Default-deny when no resolvable catalog plan (manual plan_json-only extension,
        // missing plan row, or no subscription history) is intentional — not a bug.
        if ($subscription === null || $subscription->plan_id === null) {
            return null;
        }

        $plan = $subscription->plan;

        if ($plan === null) {
            return null;
        }

        $planId = (int) $plan->id;

        $features = Cache::remember(
            self::planFeaturesCacheKey($planId),
            self::PLAN_FEATURES_TTL_SECONDS,
            static fn (): ?array => SubscriptionPlan::query()->find($planId)?->features,
        );

        $resolved = $plan->replicate();
        $resolved->features = $features;

        return $resolved;
    }

    private function resolveSubscription(int $therapistUserId): ?Subscription
    {
        if (array_key_exists($therapistUserId, $this->resolvedSubscriptions)) {
            return $this->resolvedSubscriptions[$therapistUserId];
        }

        return $this->resolvedSubscriptions[$therapistUserId] = $this->subscriptionRepository
            ->findLatestPlanSubscriptionForTherapist($therapistUserId);
    }
}
