<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A subscription to the plan; blanks are —. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PlanSubscriptionRowData extends Data
{
    public function __construct(
        public string $therapistName,
        public string $therapistEmail,
        public string $planName,
        public string $totalPrice,
        public string $discount,
        /** Y-m-d H:i */
        public string $createdAt,
        public string $cancelledAt,
        public string $notes,
    ) {}

    public static function forSubscription(Subscription $subscription): self
    {
        $name = $subscription->therapist?->fullName() ?? '';
        $email = (string) ($subscription->therapist->email ?? '');
        $planName = $subscription->plan->name
            ?? (is_array($subscription->plan_json) ? ($subscription->plan_json['name'] ?? '') : '');

        return new self(
            therapistName: $name !== '' ? $name : '—',
            therapistEmail: $email !== '' ? $email : '—',
            planName: $planName !== '' ? (string) $planName : '—',
            totalPrice: SubscriptionPlanLabels::money((float) $subscription->total_price),
            discount: SubscriptionPlanLabels::discountSnapshot(is_array($subscription->discount_json) ? $subscription->discount_json : null),
            createdAt: $subscription->created_at?->format('Y-m-d H:i') ?? '—',
            cancelledAt: $subscription->cancelled_at?->format('Y-m-d H:i') ?? '—',
            notes: ($subscription->notes !== null && $subscription->notes !== '') ? (string) $subscription->notes : '—',
        );
    }
}
