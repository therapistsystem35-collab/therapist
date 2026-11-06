<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Subscription;

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A completed plan checkout: the thank-you sheet (plan, period, total and the new access end).
 *
 * @mixin Subscription
 */
final class SubscriptionCheckoutResource extends JsonResource
{
    public function __construct(Subscription $subscription, private readonly TherapistProfile $profile)
    {
        parent::__construct($subscription);
    }

    /**
     * @return array{thank_you: array{planName: string, periodLabel: string, totalLabel: string, endsAtLabel: string}}
     */
    public function toArray(Request $request): array
    {
        /** @var Subscription $subscription */
        $subscription = $this->resource;
        $durationMonths = (int) $subscription->duration;
        $amount = (float) $subscription->total_price;

        return [
            'thank_you' => [
                'planName' => (string) ($subscription->plan?->name ?? 'your plan'),
                'periodLabel' => $durationMonths === 1 ? '1 month' : $durationMonths.' months',
                'totalLabel' => '$'.($amount === floor($amount) ? number_format($amount, 0) : number_format($amount, 2)),
                'endsAtLabel' => $this->profile->subscription_ends_at?->format('M j, Y') ?? '',
            ],
        ];
    }
}
