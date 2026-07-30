<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Interface\Repositories\ITherapistAddonRepository;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Subscriptions\Interface\Services\IExpiryNoticeService;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Subscription;
use Illuminate\Support\Carbon;

final class ExpiryNoticeService implements IExpiryNoticeService
{
    public const AI_ADDON_KEY = 'ai';

    public function __construct(
        private readonly ITherapistAddonRepository $therapistAddonRepository,
    ) {}

    public function resolveForUser(User $user): ?ExpiryNoticeData
    {
        if (! $user->isPhysioTherapist() || ! $user->is_active) {
            return null;
        }

        if (TherapistSubscriptionGuard::isLockedOut($user)) {
            return null;
        }

        $showPlanGrace = $this->shouldShowPlanGracePopup($user);
        $showAiExpiry = $this->shouldShowAiExpiryPopup($user);

        if (! $showPlanGrace && ! $showAiExpiry) {
            return null;
        }

        $daysRemaining = 0;
        if ($showPlanGrace) {
            $graceEndsAt = TherapistSubscriptionGuard::postExpiryGraceEndsAt($user);
            $daysRemaining = $graceEndsAt !== null
                ? max(0, (int) now()->startOfDay()->diffInDays($graceEndsAt->copy()->startOfDay(), false))
                : 0;
        }

        return new ExpiryNoticeData(
            showPlanGrace: $showPlanGrace,
            showAiExpiry: $showAiExpiry,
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

    public function acknowledgeAiExpiryPopup(User $user): void
    {
        $addon = $this->resolveAiAddonForPopup($user);

        if ($addon === null) {
            return;
        }

        $addon->forceFill([
            'expiry_popup_acknowledged_at' => now(),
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

    private function shouldShowAiExpiryPopup(User $user): bool
    {
        $addon = $this->resolveAiAddonForPopup($user);

        if ($addon === null) {
            return false;
        }

        $periodEnd = $addon->current_period_ends_at;
        $acknowledgedAt = $addon->expiry_popup_acknowledged_at;

        return $acknowledgedAt === null || $acknowledgedAt->lt($periodEnd);
    }

    private function resolveAiAddonForPopup(User $user): ?TherapistAddon
    {
        $addon = $this->therapistAddonRepository->findLatestForTherapistAndKey(
            (int) $user->id,
            self::AI_ADDON_KEY,
        );

        if ($addon === null) {
            return null;
        }

        if ($addon->status === AddonStatus::Expired) {
            return $addon;
        }

        if ($addon->status === AddonStatus::Active
            && $addon->current_period_ends_at instanceof Carbon
            && $addon->current_period_ends_at->isPast()) {
            return $addon;
        }

        return null;
    }
}
