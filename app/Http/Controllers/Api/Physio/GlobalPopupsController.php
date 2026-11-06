<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Subscriptions\Services\TherapistSubscriptionPopupService;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Domains\Users\Models\User;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\Shell\PhysioPopupsResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Physio global popups shown on every page: the referral gift, the expiry notice,
 * and the daily briefing.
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

        return (new PhysioPopupsResource([
            'referral_gift' => $this->popups->shouldShowReferralGift($user),
            'expiry_notice' => $this->popups->resolveExpiryNotice($user),
            'daily_briefing_seen_today' => $seenStore->hasSeenToday((int) $user->id),
        ]))->response();
    }

    /** POST /api/physio/popups/referral-gift/dismiss — PhysioReferralGiftModal::dismiss(). */
    public function dismissReferralGift(Request $request): JsonResponse
    {
        $this->popups->acknowledgeReferralGift($this->physio($request));

        return MutationResultResource::updated();
    }

    /** POST /api/physio/popups/expiry-notice/dismiss — PhysioExpiryNoticeModal::dismiss(). */
    public function dismissExpiryNotice(Request $request): JsonResponse
    {
        $user = $this->physio($request);
        $notice = $this->popups->resolveExpiryNotice($user);

        if ($notice instanceof ExpiryNoticeData && $notice->showPlanGrace) {
            $this->popups->acknowledgePlanGracePopup($user);
        }

        return MutationResultResource::updated();
    }

    private function physio(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return $user;
    }
}
