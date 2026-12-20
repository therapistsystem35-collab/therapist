<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\SubscriptionPlans;

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One subscription row on the admin plan details page.
 *
 * @mixin Subscription
 */
final class PlanSubscriptionRowResource extends JsonResource
{
    /**
     * @return array<string, string>
     */
    public function toArray(Request $request): array
    {
        /** @var Subscription $subscription */
        $subscription = $this->resource;
        $name = $subscription->therapist?->fullName() ?? '';
        $email = (string) ($subscription->therapist?->email ?? '');
        $planName = $subscription->plan?->name
            ?? (is_array($subscription->plan_json) ? ($subscription->plan_json['name'] ?? '') : '');

        return [
            'therapist_name' => $name !== '' ? $name : '—',
            'therapist_email' => $email !== '' ? $email : '—',
            'plan_name' => $planName !== '' ? (string) $planName : '—',
            'total_price' => SubscriptionPlanLabels::money((float) $subscription->total_price),
            'discount' => SubscriptionPlanLabels::discountSnapshot(is_array($subscription->discount_json) ? $subscription->discount_json : null),
            'created_at' => $subscription->created_at?->format('Y-m-d H:i') ?? '—',
            'cancelled_at' => $subscription->cancelled_at?->format('Y-m-d H:i') ?? '—',
            'notes' => ($subscription->notes !== null && $subscription->notes !== '') ? (string) $subscription->notes : '—',
        ];
    }
}
