<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\SubscriptionPlan as SubscriptionPlanName;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\PlatformMoney;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An active plan in the admin "create therapist" and "assign plan" pickers, with its live discount.
 *
 * @mixin SubscriptionPlan
 */
final class TherapistPlanOptionResource extends JsonResource
{
    public function __construct(SubscriptionPlan $plan, private readonly ?DiscountSubscriptionPlan $discount)
    {
        parent::__construct($plan);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SubscriptionPlan $plan */
        $plan = $this->resource;
        $durations = [];

        if ($plan->has_1_month) {
            $durations[] = 1;
        }
        if ($plan->has_12_month) {
            $durations[] = 12;
        }

        return [
            'id' => EncryptedId::encode((int) $plan->id),
            'name' => self::planName($plan),
            'price' => (float) $plan->price,
            'durations' => $durations,
            'duration_days' => $plan->duration_days !== null && (int) $plan->duration_days > 0 ? (int) $plan->duration_days : null,
            'allows_custom' => SubscriptionPlanPricing::supportsCustomTerms($plan),
            'discount' => $this->discount === null ? null : $this->discountPayload($this->discount),
        ];
    }

    public static function planName(SubscriptionPlan $plan): string
    {
        return SubscriptionPlanName::tryFrom((string) $plan->name)?->label() ?? ucfirst((string) $plan->name);
    }

    /**
     * @return array<string, mixed>
     */
    private function discountPayload(DiscountSubscriptionPlan $discount): array
    {
        $isPercentage = $discount->discount_type === DiscountType::Percentage;
        $value = (float) $discount->discount_value;
        $durations = array_values(array_filter(
            SubscriptionPlanPricing::billingPeriodMonths(),
            static fn (int $months): bool => SubscriptionPlanPricing::discountAppliesToPeriod($discount, $months),
        ));
        $label = $isPercentage
            ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%'
            : PlatformMoney::format($value);

        return [
            'type' => $isPercentage ? 'percentage' : 'fixed',
            'value' => $value,
            'label' => $label.' off',
            'desc' => $label.' off'.($discount->expiry_date !== null ? ' · valid until '.$discount->expiry_date->format('Y-m-d') : ''),
            'durations' => $durations,
            'durations_label' => self::durationsLabel($durations),
        ];
    }

    /**
     * "1 month", "1 month & 12 months", "1 month, 3 months & 6 months".
     *
     * @param  list<int>  $months
     */
    private static function durationsLabel(array $months): string
    {
        if ($months === []) {
            return 'No durations';
        }

        $labels = array_map(static fn (int $value): string => $value === 1 ? '1 month' : $value.' months', $months);
        $last = array_pop($labels);

        return $labels === [] ? $last : implode(', ', $labels).' & '.$last;
    }
}
