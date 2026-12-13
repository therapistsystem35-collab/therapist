<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

/**
 * Decides whether a therapist may buy/renew a plan.
 *
 * Renewal is locked only while a paid, active plan subscription has more than RENEWAL_WINDOW_DAYS
 * left. It is open in the last days, in post-expiry grace, when locked out, after a cancel, during
 * a free trial, and when access comes from validity days alone.
 */
final class SubscriptionRenewalGate
{
    public const int RENEWAL_WINDOW_DAYS = 7;

    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
    ) {}

    public function isLocked(User $user): bool
    {
        if (! $user->isPhysioTherapist() || ! (bool) $user->is_active) {
            return true;
        }

        return $this->renewalOpensAt($user) !== null;
    }

    /**
     * When renewal opens for a therapist whose running plan still locks it; null when nothing does.
     */
    public function renewalOpensAt(User $user): ?Carbon
    {
        if (! TherapistSubscriptionGuard::hasActiveSubscriptionWindow($user)) {
            return null;
        }

        $opensAt = $user->therapistProfile?->subscription_ends_at?->copy()->subDays(self::RENEWAL_WINDOW_DAYS);

        if ($opensAt === null || ! $opensAt->isFuture()) {
            return null;
        }

        $subscription = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist((int) $user->id);

        if ($subscription === null
            || $subscription->status !== SubscriptionStatus::Active
            || (bool) $subscription->plan?->is_free_trial) {
            return null;
        }

        return $opensAt;
    }

    public function lockedMessage(User $user): string
    {
        $opensAt = $this->renewalOpensAt($user);

        return $opensAt === null
            ? __('subscription.renewal_locked')
            : __('subscription.renewal_locked_until', ['date' => $opensAt->format('M j, Y')]);
    }
}
