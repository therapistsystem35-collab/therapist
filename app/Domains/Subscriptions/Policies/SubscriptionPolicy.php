<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Policies;

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Services\SubscriptionRenewalGate;
use App\Domains\Users\Models\User;

class SubscriptionPolicy
{
    public function __construct(
        private readonly SubscriptionRenewalGate $renewalGate,
    ) {}

    /**
     * Renewal stays closed only while a paid plan is still running.
     */
    public function subscribe(User $user): bool
    {
        return $user->isTherapist()
            && ! $this->renewalGate->isLocked($user);
    }

    public function cancel(User $user, Subscription $subscription): bool
    {
        return $user->isTherapist()
            && (int) $subscription->therapist_id === (int) $user->id;
    }
}
