<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Shell;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/physio/popups: which global popups are pending. The resource is
 * `['referral_gift' => bool, 'expiry_notice' => ?ExpiryNoticeData, 'daily_briefing_seen_today' => bool]`.
 */
final class PhysioPopupsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{referral_gift: bool, expiry_notice: ?ExpiryNoticeData, daily_briefing_seen_today: bool} $state */
        $state = $this->resource;
        $notice = $state['expiry_notice'];

        return [
            'referral_gift' => $state['referral_gift'],
            'expiry_notice' => $notice instanceof ExpiryNoticeData ? [
                'show_plan_grace' => $notice->showPlanGrace,
                'plan_grace_days_remaining' => $notice->planGraceDaysRemaining,
                'subscription_path' => $notice->subscriptionPath,
            ] : null,
            'daily_briefing_seen_today' => $state['daily_briefing_seen_today'],
        ];
    }
}
