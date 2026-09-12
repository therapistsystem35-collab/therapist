<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Subscriptions\Interface\Services\IExpiryNoticeService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Subscription;

final class ExpiryNoticeService implements IExpiryNoticeService
{
    public function resolveForUser(User $user): ?ExpiryNoticeData
    {
        if (! $user->isPhysioTherapist() || ! $user->is_active) {
            return null;
        }

        if (TherapistSubscriptionGuard::isLockedOut($user)) {
            return null;
        }

        if (! $this->shouldShowPlanGracePopup($user)) {
            return null;
        }

        $graceEndsAt = TherapistSubscriptionGuard::postExpiryGraceEndsAt($user);
        $daysRemaining = $graceEndsAt !== null
            ? max(0, (int) now()->startOfDay()->diffInDays($graceEndsAt->copy()->startOfDay(), false))
            : 0;

        return new ExpiryNoticeData(
            showPlanGrace: true,
            planGraceDaysRemaining: $daysRemaining,
            subscriptionPath: TherapistSubscriptionGuard::subscriptionPath(),
            billingPath: Subscription::getUrl(panel: 'physio'),
        );
    }

    public function acknowledgePlanGracePopup(User $user): void
    {
        $profile = $user->therapistProfile;

        if ($profile === null) {
            return;
        }

        $profile->forceFill([
            'plan_expiry_popup_acknowledged_at' => now(),
        ])->save();
    }

    private function shouldShowPlanGracePopup(User $user): bool
    {
        if (! TherapistSubscriptionGuard::isInGraceWindow($user)) {
            return false;
        }

        $profile = $user->therapistProfile;
        $endsAt = $profile?->subscription_ends_at;

        if ($profile === null || $endsAt === null) {
            return false;
        }

        $acknowledgedAt = $profile->plan_expiry_popup_acknowledged_at;

        return $acknowledgedAt === null || $acknowledgedAt->lt($endsAt);
    }
}
