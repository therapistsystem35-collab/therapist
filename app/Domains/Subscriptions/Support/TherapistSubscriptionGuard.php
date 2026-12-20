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
        return __('subscription.read_only');
    }

    public static function subscriptionPath(): string
    {
        return '/physio-dashboard/subscription';
    }

    /**
     * The therapist writes that still work once the account is read only: renew, password, sign out,
     * downloads of their own data, and requests that only read or remember what is on screen.
     */
    private const string WRITABLE_WHEN_READ_ONLY = '#^(api/physio/(subscription(/cancel)?|settings/password|popups/[^/]+/dismiss|patients/search|exercises/active/(filter|preview)|calendar/view|ui-prefs/period|notifications/[^/]+/export-download)|physio-dashboard/(logout|exports/.+))$#';

    /**
     * After the grace a therapist can still view everything; only the writes above get through.
     * Paths outside the therapist panel are not this guard's business.
     */
    public static function allowsWhileReadOnly(Request $request): bool
    {
        $path = trim($request->path(), '/');

        if ($request->isMethodSafe()
            || (! str_starts_with($path, 'api/physio') && ! str_starts_with($path, 'physio-dashboard'))) {
            return true;
        }

        return preg_match(self::WRITABLE_WHEN_READ_ONLY, $path) === 1;
    }

    private static function resolveSubscriptionEndsAt(User $user): ?Carbon
    {
        $user->loadMissing('therapistProfile');

        return $user->therapistProfile?->subscription_ends_at;
    }
}
