<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Users\Models\User;

final class TherapistSubscriptionGuard
{
    public static function isExpired(User $user): bool
    {
        if (! $user->isTherapist()) {
            return false;
        }

        $user->loadMissing('therapistProfile');

        $endsAt = $user->therapistProfile?->subscription_ends_at;

        return $endsAt !== null && $endsAt->isPast();
    }

    public static function blockedMessage(): string
    {
        return 'Your subscription has expired. Contact your administrator to renew access.';
    }
}
