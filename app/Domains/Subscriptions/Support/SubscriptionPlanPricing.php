<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Support\Carbon;

final class SubscriptionPlanPricing
{
    /**
     * @return list<int>
     */
    public static function billingPeriodMonths(): array
    {
        return [1, 12];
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

    public static function formatMoney(float $amount): string
    {
        $formatted = $amount === floor($amount)
            ? number_format($amount, 0)
            : number_format($amount, 2);

        return '$'.$formatted;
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

        return self::formatMoney($value).' off';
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
