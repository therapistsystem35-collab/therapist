<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;

/**
 * Decides whether a therapist may buy/renew a plan.
 *
 * Renewal is locked only while a paid plan subscription is still running. Access granted by
 * validity days (admin manual days, expiry grace, referral gifts) or by a cancelled plan in its
 * grace period leaves renewal open, so the therapist can move onto a plan at any time.
 */
final class SubscriptionRenewalGate
{
    public function __construct(
        private readonly ISubscriptionRepository $subscriptionRepository,
    ) {}

    public function isLocked(User $user): bool
    {
        if (! $user->isPhysioTherapist() || ! (bool) $user->is_active) {
            return true;
        }

        if (! TherapistSubscriptionGuard::hasActiveSubscriptionWindow($user)) {
            return false;
        }

        return $this->subscriptionRepository
            ->findLatestCancellablePlanSubscriptionForTherapist((int) $user->id) !== null;
    }

    public function lockedMessage(User $user): string
    {
        $user->loadMissing('therapistProfile');
        $endsAtLabel = $user->therapistProfile?->subscription_ends_at?->format('M j, Y');

        if ($endsAtLabel === null) {
            return 'Your current plan is still active. Renewal opens when it expires.';
        }

        return 'Renewal opens on '.$endsAtLabel.', when your current plan expires.';
    }
}
