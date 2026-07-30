<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Interface\Services\IReferralGiftPopupService;
use App\Domains\Users\Models\User;

final class ReferralGiftPopupService implements IReferralGiftPopupService
{
    public function shouldShowPopup(User $user): bool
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

    public function acknowledgePopup(User $user): void
    {
        $profile = $user->therapistProfile;

        if ($profile === null) {
            return;
        }

        $profile->forceFill([
            'referral_gift_popup_acknowledged_at' => now(),
        ])->save();
    }
}
