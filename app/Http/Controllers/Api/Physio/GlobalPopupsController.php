<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Subscriptions\Services\TherapistSubscriptionPopupService;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The Physio global popups mounted on every page (today: BODY_END Livewire components
 * PhysioReferralGiftModal, PhysioExpiryNoticeModal, PhysioDailyBriefing).
 *
 * Priority stays: referral gift → expiry notice → daily briefing, never two at once. The SPA shows the first
 * pending one and refetches this state after each dismiss.
 */
final class GlobalPopupsController
{
    public function __construct(
        private readonly TherapistSubscriptionPopupService $popups,
    ) {}

    /** GET /api/physio/popups */
    public function show(Request $request, DailyBriefingSeenStore $seenStore): JsonResponse
    {
        $user = $this->physio($request);
        $notice = $this->popups->resolveExpiryNotice($user);

        return response()->json(['data' => [
            'referral_gift' => $this->popups->shouldShowReferralGift($user),
            'expiry_notice' => $notice instanceof ExpiryNoticeData ? [
                'show_plan_grace' => $notice->showPlanGrace,
                'plan_grace_days_remaining' => $notice->planGraceDaysRemaining,
                'subscription_path' => $notice->subscriptionPath,
            ] : null,
            'daily_briefing_seen_today' => $seenStore->hasSeenToday((int) $user->id),
        ]]);
    }

    /** POST /api/physio/popups/referral-gift/dismiss — PhysioReferralGiftModal::dismiss(). */
    public function dismissReferralGift(Request $request): Response
    {
        $this->popups->acknowledgeReferralGift($this->physio($request));

        return response()->noContent();
    }

    /** POST /api/physio/popups/expiry-notice/dismiss — PhysioExpiryNoticeModal::dismiss(). */
    public function dismissExpiryNotice(Request $request): Response
    {
        $user = $this->physio($request);
        $notice = $this->popups->resolveExpiryNotice($user);

        if ($notice instanceof ExpiryNoticeData && $notice->showPlanGrace) {
            $this->popups->acknowledgePlanGracePopup($user);
        }

        return response()->noContent();
    }

    private function physio(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return $user;
    }
}
