<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;

/**
 * Hide nav + deny Filament page access when the therapist subscription window has ended.
 * Do not use on the Subscription page (allowlisted renew surface).
 */
trait RequiresActiveTherapistSubscription
{
    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        if ($user instanceof User && TherapistSubscriptionGuard::isExpired($user)) {
            return false;
        }

        return static::navigationVisibleByDefault();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->isPhysioTherapist()) {
            return false;
        }

        return TherapistSubscriptionGuard::canUsePanelFeatures($user);
    }

    protected static function navigationVisibleByDefault(): bool
    {
        return true;
    }
}
