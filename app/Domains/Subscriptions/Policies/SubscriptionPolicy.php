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
     * Renewal stays closed only while a paid plan has more than the renewal window left.
     */
    public function subscribe(User $user): bool
    {
        return $user->isTherapist()
            && ! $this->renewalGate->isLocked($user);
    }

    /**
     * Admin may assign or extend a therapist subscription (plan / manual days / gifts).
     */
    public function assignForTherapist(User $user): bool
    {
        return $user->isAdmin();
    }

    public function cancel(User $user, Subscription $subscription): bool
    {
        return $user->isTherapist()
            && (int) $subscription->therapist_id === (int) $user->id;
    }
}
