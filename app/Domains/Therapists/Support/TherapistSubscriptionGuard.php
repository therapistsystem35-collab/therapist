<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Users\Models\User;
use Illuminate\Http\Request;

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

    public static function hasActiveSubscriptionWindow(User $user): bool
    {
        if (! $user->isTherapist()) {
            return false;
        }

        $user->loadMissing('therapistProfile');

        $endsAt = $user->therapistProfile?->subscription_ends_at;

        return $endsAt !== null && $endsAt->isFuture();
    }

    /**
     * Full physio panel features (not subscription-only soft lock).
     */
    public static function canUsePanelFeatures(User $user): bool
    {
        return $user->isPhysioTherapist()
            && (bool) $user->is_active
            && ! self::isExpired($user);
    }

    public static function blockedMessage(): string
    {
        return 'Your subscription has expired. Choose a plan to restore access.';
    }

    public static function subscriptionPath(): string
    {
        return '/physio-dashboard/subscription';
    }

    /**
     * Routes an expired therapist may still hit (renew + sign out).
     */
    public static function isAllowlistedWhenExpired(Request $request): bool
    {
        $path = trim($request->path(), '/');

        if ($path === 'physio-dashboard/logout' || str_starts_with($path, 'physio-dashboard/logout/')) {
            return true;
        }

        if ($path === 'physio-dashboard/subscription' || str_starts_with($path, 'physio-dashboard/subscription/')) {
            return true;
        }

        if ($request->is('livewire/*')) {
            return self::livewireRequestIsForSubscription($request);
        }

        return false;
    }

    private static function livewireRequestIsForSubscription(Request $request): bool
    {
        $referer = (string) $request->headers->get('referer', '');

        if ($referer !== '' && str_contains($referer, '/physio-dashboard/subscription')) {
            return true;
        }

        $payload = $request->all();
        $encoded = json_encode($payload);

        if (! is_string($encoded) || $encoded === '') {
            return false;
        }

        return str_contains($encoded, 'Filament\\\\Physio\\\\Pages\\\\Subscription')
            || str_contains($encoded, 'Filament\\Physio\\Pages\\Subscription')
            || str_contains($encoded, 'physio.pages.subscription');
    }
}
