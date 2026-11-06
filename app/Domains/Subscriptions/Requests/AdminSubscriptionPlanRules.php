<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Requests;

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use Illuminate\Validation\Rule;

/**
 * Admin subscription plans, add-ons and plan discounts (subscription plans and plan details pages).
 */
final class AdminSubscriptionPlanRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function listFilters(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:all,active,inactive'],
            'billing' => ['sometimes', 'string', 'in:all,1,12'],
        ];
    }

    /**
     * The plan form; `$ignoreId` is the plan being edited, so its own name stays unique.
     *
     * @return array<string, list<string>>
     */
    public static function plan(?int $ignoreId = null): array
    {
        $constraints = SubscriptionPlanFormMapper::planFieldConstraints();
        $unique = 'unique:subscription_plans,name'.($ignoreId !== null ? ','.$ignoreId : '');

        return [
            'name' => ['required', 'string', 'min:'.$constraints['name_min'], 'max:'.$constraints['name_max'], $unique],
            'price' => ['required', 'numeric', 'min:'.$constraints['price_min'], 'lt:'.$constraints['price_lt']],
            'max_patients' => ['required', 'integer', 'min:0', 'lt:'.$constraints['max_patients_lt']],
            'max_storage_gb' => ['required', 'integer', 'min:0', 'max:'.$constraints['max_storage_gb_max']],
            'desc' => ['nullable', 'string', 'max:'.$constraints['desc_max']],
            'is_active' => ['boolean'],
            'has_1_month' => ['boolean'],
            'has_12_month' => ['boolean'],
            'duration_days' => ['nullable', 'integer', 'min:'.$constraints['duration_days_min'], 'max:'.$constraints['duration_days_max']],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function addon(): array
    {
        $constraints = SubscriptionPlanFormMapper::planFieldConstraints();

        return [
            'price' => ['required', 'numeric', 'min:'.$constraints['price_min'], 'lt:'.$constraints['price_lt']],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function detailFilters(): array
    {
        return [
            'type' => ['sometimes', 'string', 'in:all,percentage,fixed'],
            'status' => ['sometimes', 'string', 'in:all,active,inactive'],
            'subscriptions_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function discountToggle(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }

    /**
     * A new discount on a plan priced `$planPrice`: a percentage stays at or under 100, a fixed
     * amount at or under the plan price.
     *
     * @return array<string, list<mixed>>
     */
    public static function discount(string $discountType, float $planPrice): array
    {
        $valueMax = self::isPercentage($discountType) ? 100 : min(100000, $planPrice);

        return [
            'discount_type' => ['required', 'string', Rule::in(DiscountType::values())],
            'discount_value' => ['required', 'numeric', 'min:0.01', 'max:'.$valueMax],
            'is_active' => ['boolean'],
            'expiry_date' => ['nullable', 'date', 'after:today'],
            'has_1_month' => ['boolean'],
            'has_12_month' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function discountMessages(string $discountType, float $planPrice): array
    {
        return [
            'discount_type.required' => 'Choose a discount type.',
            'discount_value.required' => 'Enter a discount value.',
            'discount_value.min' => 'The discount value must be greater than zero.',
            'discount_value.max' => self::isPercentage($discountType)
                ? 'The percentage cannot exceed 100.'
                : 'The fixed amount cannot exceed the plan price ('.SubscriptionPlanLabels::money($planPrice).').',
            'expiry_date.after' => 'The expiry date must be in the future.',
        ];
    }

    private static function isPercentage(string $discountType): bool
    {
        return $discountType === DiscountType::Percentage->value;
    }
}
