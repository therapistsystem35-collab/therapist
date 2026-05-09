<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Policies;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;

class SubscriptionPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, SubscriptionPlan $plan): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, SubscriptionPlan $plan): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, SubscriptionPlan $plan): bool
    {
        return $user->isAdmin();
    }
}
