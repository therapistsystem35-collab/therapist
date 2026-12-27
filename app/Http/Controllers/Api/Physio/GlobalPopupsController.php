<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Subscriptions\Services\TherapistSubscriptionPopupService;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Shell\PhysioPopupsData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;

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
    public function show(DailyBriefingSeenStore $seenStore): JsonResponse
    {
        $user = PhysioRecords::therapist();

        return new JsonResponse(['data' => PhysioPopupsData::forState([
            'referral_gift' => $this->popups->shouldShowReferralGift($user),
            'expiry_notice' => $this->popups->resolveExpiryNotice($user),
            'daily_briefing_seen_today' => $seenStore->hasSeenToday((int) $user->id),
        ])]);
    }

    /** POST /api/physio/popups/referral-gift/dismiss — PhysioReferralGiftModal::dismiss(). */
    public function dismissReferralGift(): JsonResponse
    {
        $this->popups->acknowledgeReferralGift(PhysioRecords::therapist());

        return MutationResultResource::updated();
    }

    /** POST /api/physio/popups/expiry-notice/dismiss — PhysioExpiryNoticeModal::dismiss(). */
    public function dismissExpiryNotice(): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $notice = $this->popups->resolveExpiryNotice($user);

        if ($notice instanceof ExpiryNoticeData && $notice->showPlanGrace) {
            $this->popups->acknowledgePlanGracePopup($user);
        }

        return MutationResultResource::updated();
    }
}
