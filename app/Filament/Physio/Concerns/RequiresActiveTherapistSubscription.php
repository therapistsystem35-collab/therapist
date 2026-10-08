<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;

/**
 * Hide nav + deny Filament page access when the therapist is hard-locked after post-expiry grace.
 * During post-expiry grace, access behaves like an active subscription.
 * Do not use on the Subscription page (always allowlisted renew surface).
 */
trait RequiresActiveTherapistSubscription
{
    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        if ($user instanceof User && TherapistSubscriptionGuard::isLockedOut($user)) {
            return static::accessibleWhenSubscriptionLocked();
        }

        return static::navigationVisibleByDefault();
    }

    public static function canAccess(): bool
    {
        if (static::deniesPageAccess()) {
            return false;
        }

        $user = auth()->user();

        if (! $user instanceof User || ! $user->isPhysioTherapist()) {
            return false;
        }

        if (! (bool) $user->is_active) {
            return false;
        }

        if (TherapistSubscriptionGuard::isLockedOut($user)) {
            return static::accessibleWhenSubscriptionLocked();
        }

        return true;
    }

    /**
     * Pages reachable while hard-locked (Subscription + Settings override to true).
     */
    protected static function accessibleWhenSubscriptionLocked(): bool
    {
        return false;
    }

    protected static function navigationVisibleByDefault(): bool
    {
        return true;
    }

    /**
     * Temporary page hold that still allows the sidebar entry to be registered.
     */
    protected static function deniesPageAccess(): bool
    {
        return false;
    }
}
