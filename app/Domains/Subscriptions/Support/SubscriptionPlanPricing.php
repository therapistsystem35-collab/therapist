<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Support\Carbon;

final class SubscriptionPlanPricing
{
    public const CUSTOM_MIN_MONTHS = 1;

    public const CUSTOM_MAX_MONTHS = 12;

    public const CUSTOM_DISCOUNT_SOURCE = 'admin_custom';

    /**
     * @return list<int>
     */
    public static function billingPeriodMonths(): array
    {
        return [1, 12];
    }

    /**
     * Custom admin terms replace the catalog billing period with an arbitrary
     * month count and a one-off discount. Free-trial plans and day-only plans
     * keep their fixed window.
     */
    public static function supportsCustomTerms(SubscriptionPlan $plan): bool
    {
        if ((bool) $plan->is_free_trial) {
            return false;
        }

        return (bool) $plan->has_1_month || (bool) $plan->has_12_month;
    }

    public static function isValidCustomMonths(int $months): bool
    {
        return $months >= self::CUSTOM_MIN_MONTHS && $months <= self::CUSTOM_MAX_MONTHS;
    }

    public static function isValidCustomPercent(float $percent): bool
    {
        return $percent >= 0.0 && $percent <= 100.0;
    }

    public static function computeTotalFromPercent(float $monthlyPrice, int $months, float $percent): float
    {
        $total = $monthlyPrice * $months;

        return round(max($total - ($total * ($percent / 100)), 0.0), 2);
    }

    /**
     * Per-therapist discount snapshot. Deliberately not persisted to
     * discount_subscription_plans so it cannot leak into other therapists,
     * plan assignment, or physio self-checkout.
     *
     * @return array<string, mixed>
     */
    public static function customDiscountSnapshot(float $percent): array
    {
        return [
            'source' => self::CUSTOM_DISCOUNT_SOURCE,
            'discount_type' => DiscountType::Percentage->value,
            'discount_value' => round($percent, 2),
            'is_active' => true,
            'expiry_date' => null,
            'has_1_month' => false,
            'has_12_month' => false,
        ];
    }

    public static function billingPeriodFieldForMonths(int $months): ?string
    {
        return match ($months) {
            1 => 'has_1_month',
            12 => 'has_12_month',
            default => null,
        };
    }

    public static function planSupportsPeriod(SubscriptionPlan $plan, int $months): bool
    {
        $field = self::billingPeriodFieldForMonths($months);

        if ($field === null) {
            return false;
        }

        return (bool) $plan->{$field};
    }

    public static function discountAppliesToPeriod(DiscountSubscriptionPlan $discount, int $months): bool
    {
        $field = self::billingPeriodFieldForMonths($months);

        if ($field === null) {
            return false;
        }

        return (bool) $discount->{$field};
    }

    public static function isDiscountCurrentlyValid(DiscountSubscriptionPlan $discount): bool
    {
        if (! $discount->is_active) {
            return false;
        }

        if ($discount->expiry_date !== null && $discount->expiry_date->isBefore(Carbon::today())) {
            return false;
        }

        return true;
    }

    /**
     * The discount when it is valid today and covers the billing period, else null.
     */
    public static function applicableDiscount(?DiscountSubscriptionPlan $discount, int $months): ?DiscountSubscriptionPlan
    {
        if ($discount === null) {
            return null;
        }

        if (! self::isDiscountCurrentlyValid($discount)) {
            return null;
        }

        if (! self::discountAppliesToPeriod($discount, $months)) {
            return null;
        }

        return $discount;
    }

    public static function computeTotal(float $monthlyPrice, int $months, ?DiscountSubscriptionPlan $discount): float
    {
        $total = $monthlyPrice * $months;

        if ($discount === null) {
            return round(max($total, 0.0), 2);
        }

        $value = (float) $discount->discount_value;

        if ($discount->discount_type === DiscountType::Percentage) {
            $total -= $total * ($value / 100);
        } else {
            $total -= $value;
        }

        return round(max($total, 0.0), 2);
    }

    public static function monthlyEquivalent(float $total, int $months): float
    {
        if ($months <= 1) {
            return round(max($total, 0.0), 2);
        }

        return round(max($total, 0.0) / $months, 0);
    }

    public static function formatDiscountLabel(DiscountSubscriptionPlan $discount): string
    {
        $value = (float) $discount->discount_value;
        $type = $discount->discount_type instanceof DiscountType
            ? $discount->discount_type
            : DiscountType::tryFrom((string) $discount->discount_type);

        if ($type === DiscountType::Percentage) {
            return rtrim(rtrim(number_format($value, 2), '0'), '.').'% off';
        }

        return PlatformMoney::format($value).' off';
    }

    public static function formatStorage(int $mb): string
    {
        if ($mb >= 1024) {
            $gb = $mb / 1024;

            return ($gb === floor($gb) ? (string) (int) $gb : number_format($gb, 1)).' GB';
        }

        return $mb.' MB';
    }

    public static function periodLabel(int $months): string
    {
        return $months === 1 ? '1 month' : $months.' months';
    }
}
