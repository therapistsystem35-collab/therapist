<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Policies;

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Users\Models\User;

class SubscriptionPolicy
{
    public function subscribe(User $user): bool
    {
        return $user->isTherapist();
    }

    public function cancel(User $user, Subscription $subscription): bool
    {
        return $user->isTherapist()
            && (int) $subscription->therapist_id === (int) $user->id;
    }
}
