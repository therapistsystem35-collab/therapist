<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Presenters;

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\PlatformMoney;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;

/**
 * Display labels for subscription plans and their discounts (admin plan cards and plan details).
 */
final class SubscriptionPlanLabels
{
    public static function money(float $amount): string
    {
        return PlatformMoney::format($amount);
    }

    public static function storage(int $mb): string
    {
        return SubscriptionPlanPricing::formatStorage($mb);
    }

    public static function planBillingPeriods(SubscriptionPlan $plan): string
    {
        return self::periods([
            $plan->has_1_month ? '1 month' : null,
            $plan->has_12_month ? '12 months' : null,
            $plan->duration_days !== null && (int) $plan->duration_days > 0 ? ((int) $plan->duration_days).' days' : null,
        ]);
    }

    public static function discountBillingPeriods(DiscountSubscriptionPlan $discount): string
    {
        return self::periods([
            $discount->has_1_month ? '1 month' : null,
            $discount->has_12_month ? '12 months' : null,
        ]);
    }

    public static function discountValue(?DiscountType $type, float $value): string
    {
        return $type === DiscountType::Percentage ? self::percent($value) : self::money($value);
    }

    /**
     * The discount stored on a subscription when it was bought.
     *
     * @param  array<string, mixed>|null  $snapshot
     */
    public static function discountSnapshot(?array $snapshot): string
    {
        if ($snapshot === null || $snapshot === []) {
            return 'None';
        }

        $value = (float) ($snapshot['discount_value'] ?? 0);

        return ($snapshot['discount_type'] ?? null) === DiscountType::Percentage->value
            ? self::percent($value)
            : self::money($value);
    }

    private static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), '0'), '.').'%';
    }

    /**
     * @param  list<string|null>  $periods
     */
    private static function periods(array $periods): string
    {
        $labels = array_values(array_filter($periods));

        return $labels !== [] ? implode(', ', $labels) : 'None selected';
    }
}
