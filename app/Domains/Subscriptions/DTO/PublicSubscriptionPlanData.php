<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Gateways\DemoSubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\PlatformMoney;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;

final readonly class PublicSubscriptionPlanData
{
    /**
     * @param  list<string>  $billingPeriodLabels
     * @param  list<array{label: string, value: string}>  $limits
     */
    public function __construct(
        public string $name,
        public ?string $description,
        public ?string $monthlyPriceLabel,
        public ?string $monthlyPriceAccessibleLabel,
        public array $billingPeriodLabels,
        public ?string $discountLabel,
        public ?string $discountDetails,
        public array $limits,
    ) {}

    public static function fromModel(SubscriptionPlan $plan): self
    {
        $monthlyPrice = (float) $plan->price;
        $currency = DemoSubscriptionPaymentGateway::DEFAULT_CURRENCY;
        $billingPeriodLabels = self::billingPeriodLabels($plan);
        $discount = $plan->relationLoaded('discounts')
            ? $plan->discounts->first(
                static fn (DiscountSubscriptionPlan $candidate): bool => SubscriptionPlanPricing::isDiscountCurrentlyValid($candidate),
            )
            : null;

        return new self(
            name: trim((string) $plan->name),
            description: self::nullableTrimmedString($plan->desc),
            monthlyPriceLabel: $monthlyPrice > 0
                ? PlatformMoney::format($monthlyPrice, $currency)
                : null,
            monthlyPriceAccessibleLabel: $monthlyPrice > 0
                ? self::plainAmount($monthlyPrice).' '.$currency.' per month'
                : null,
            billingPeriodLabels: $billingPeriodLabels,
            discountLabel: $discount !== null ? self::discountLabel($discount, $currency) : null,
            discountDetails: $discount !== null
                ? self::discountDetails($discount, $plan, $billingPeriodLabels)
                : null,
            limits: self::publicLimits($plan),
        );
    }

    /**
     * @return list<string>
     */
    private static function billingPeriodLabels(SubscriptionPlan $plan): array
    {
        $labels = [];

        foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
            if (SubscriptionPlanPricing::planSupportsPeriod($plan, $months)) {
                $labels[] = SubscriptionPlanPricing::periodLabel($months);
            }
        }

        return $labels;
    }

    private static function discountLabel(DiscountSubscriptionPlan $discount, string $currency): string
    {
        if ($discount->discount_type === DiscountType::Percentage) {
            return rtrim(rtrim(number_format((float) $discount->discount_value, 2), '0'), '.').'% off';
        }

        return PlatformMoney::format((float) $discount->discount_value, $currency).' off';
    }

    /**
     * @param  list<string>  $fallbackPeriodLabels
     */
    private static function discountDetails(
        DiscountSubscriptionPlan $discount,
        SubscriptionPlan $plan,
        array $fallbackPeriodLabels,
    ): string {
        $periodLabels = [];

        foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
            if (
                SubscriptionPlanPricing::planSupportsPeriod($plan, $months)
                && SubscriptionPlanPricing::discountAppliesToPeriod($discount, $months)
            ) {
                $periodLabels[] = SubscriptionPlanPricing::periodLabel($months);
            }
        }

        if ($periodLabels === []) {
            $periodLabels = $fallbackPeriodLabels;
        }

        $parts = [];
        if ($periodLabels !== []) {
            $parts[] = 'Available for '.implode(', ', $periodLabels);
        }
        if ($discount->expiry_date !== null) {
            $parts[] = 'Valid until '.$discount->expiry_date->format('M j, Y');
        }

        return implode(' · ', $parts);
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private static function publicLimits(SubscriptionPlan $plan): array
    {
        $limits = [];

        if ((int) $plan->max_patients > 0) {
            $limits[] = [
                'label' => 'Patient limit',
                'value' => 'Up to '.number_format((int) $plan->max_patients).' patients',
            ];
        }

        if ((int) $plan->max_storage_mb > 0) {
            $limits[] = [
                'label' => 'Storage limit',
                'value' => SubscriptionPlanPricing::formatStorage((int) $plan->max_storage_mb).' storage',
            ];
        }

        return $limits;
    }

    private static function nullableTrimmedString(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }

    private static function plainAmount(float $amount): string
    {
        return $amount === floor($amount)
            ? number_format($amount, 0)
            : number_format($amount, 2);
    }
}
