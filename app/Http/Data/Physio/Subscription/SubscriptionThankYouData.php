<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use App\Core\Support\DisplayDate;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Support\PlatformMoney;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Models\TherapistProfile;
use Spatie\LaravelData\Data;

/** The thank-you sheet after a demo checkout (keys in camelCase, as the sheet always read them). */
final class SubscriptionThankYouData extends Data
{
    public function __construct(
        public string $planName,
        public string $periodLabel,
        public string $totalLabel,
        public string $endsAtLabel,
    ) {}

    public static function forSubscription(Subscription $subscription, TherapistProfile $profile): self
    {
        return new self(
            planName: (string) ($subscription->plan->name ?? 'your plan'),
            periodLabel: SubscriptionPlanPricing::periodLabel((int) $subscription->duration),
            totalLabel: PlatformMoney::format($subscription->total_price),
            endsAtLabel: $profile->subscription_ends_at?->format(DisplayDate::FORMAT) ?? '',
        );
    }
}
