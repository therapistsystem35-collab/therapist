<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Core\Auth\Support\SpaPanelCutover;
use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;

final class TherapistSubscriptionPopupService
{
    public function shouldShowReferralGift(User $user): bool
    {
        if (! $user->isPhysioTherapist() || ! $user->is_active) {
            return false;
        }

        $profile = $user->therapistProfile;

        if ($profile === null || $profile->referral_gift_granted_at === null) {
            return false;
        }

        $acknowledgedAt = $profile->referral_gift_popup_acknowledged_at;

        return $acknowledgedAt === null || $acknowledgedAt->lt($profile->referral_gift_granted_at);
    }

    public function acknowledgeReferralGift(User $user): void
    {
        $profile = $user->therapistProfile;

        if ($profile === null) {
            return;
        }

        $profile->forceFill([
            'referral_gift_popup_acknowledged_at' => now(),
        ])->save();
    }

    public function resolveExpiryNotice(User $user): ?ExpiryNoticeData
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
            billingPath: SpaPanelCutover::physioSubscriptionHome(),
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
