<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Policies;

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Users\Models\User;

class PaymentPolicy
{
    public function update(User $user, Payment $payment): bool
    {
        return $user->isAdmin();
    }
}
