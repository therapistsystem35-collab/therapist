<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Sync billing / lockout checks for therapists (capability port — not Events).
 */
final class TherapistSubscriptionGuard
{
    public const int POST_EXPIRY_GRACE_DAYS = 3;

    public static function isExpired(User $user): bool
    {
        if (! $user->isTherapist()) {
            return false;
        }

        $endsAt = self::resolveSubscriptionEndsAt($user);

        return $endsAt !== null && $endsAt->isPast();
    }

    /**
     * Post-expiry grace: subscription_ends_at has passed but the lockout window has not.
     */
    public static function isInGraceWindow(User $user): bool
    {
        if (! self::isExpired($user)) {
            return false;
        }

        $graceEndsAt = self::postExpiryGraceEndsAt($user);

        return $graceEndsAt !== null && now()->lte($graceEndsAt);
    }

    /**
     * Hard lockout after the post-expiry grace window ends.
     */
    public static function isLockedOut(User $user): bool
    {
        if (! self::isExpired($user)) {
            return false;
        }

        $graceEndsAt = self::postExpiryGraceEndsAt($user);

        return $graceEndsAt !== null && now()->gt($graceEndsAt);
    }

    public static function hasActiveSubscriptionWindow(User $user): bool
    {
        if (! $user->isTherapist()) {
            return false;
        }

        $endsAt = self::resolveSubscriptionEndsAt($user);

        return $endsAt !== null && $endsAt->isFuture();
    }

    /**
     * Full physio panel features (active subscription or post-expiry grace — not hard-locked).
     */
    public static function canUsePanelFeatures(User $user): bool
    {
        return $user->isPhysioTherapist()
            && (bool) $user->is_active
            && ! self::isLockedOut($user);
    }

    public static function postExpiryGraceEndsAt(User $user): ?Carbon
    {
        $endsAt = self::resolveSubscriptionEndsAt($user);

        if ($endsAt === null || ! $endsAt->isPast()) {
            return null;
        }

        return $endsAt->copy()->addDays(self::POST_EXPIRY_GRACE_DAYS);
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
     * Routes a hard-locked therapist may still hit (renew, account settings, sign out).
     */
    public static function isAllowlistedWhenLockedOut(Request $request): bool
    {
        $path = trim($request->path(), '/');

        if ($path === 'physio-dashboard/logout' || str_starts_with($path, 'physio-dashboard/logout/')) {
            return true;
        }

        if ($path === 'physio-dashboard/subscription' || str_starts_with($path, 'physio-dashboard/subscription/')) {
            return true;
        }

        if ($path === 'physio-dashboard/settings' || str_starts_with($path, 'physio-dashboard/settings/')) {
            return true;
        }

        // The React pages call these while a locked therapist is on subscription or settings.
        // Daily briefing, theme save, badge refresh and export download stay blocked.
        $spaAllowed = [
            'api/physio/subscription',
            'api/physio/settings',
            'api/physio/shell',
            'api/physio/brief-usage',
            'api/physio/popups',
        ];

        foreach ($spaAllowed as $allowed) {
            if ($path === $allowed || str_starts_with($path, $allowed.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @deprecated Use isAllowlistedWhenLockedOut — kept for callers not yet migrated.
     */
    public static function isAllowlistedWhenExpired(Request $request): bool
    {
        return self::isAllowlistedWhenLockedOut($request);
    }

    private static function resolveSubscriptionEndsAt(User $user): ?Carbon
    {
        $user->loadMissing('therapistProfile');

        return $user->therapistProfile?->subscription_ends_at;
    }
}
