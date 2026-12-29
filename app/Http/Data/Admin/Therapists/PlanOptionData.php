<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\SubscriptionPlan as SubscriptionPlanName;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\PlatformMoney;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A plan the admin can assign to a therapist. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PlanOptionData extends Data
{
    /**
     * @param  list<int>  $durations  billing periods in months
     */
    public function __construct(
        public string $id,
        public string $name,
        public float $price,
        public array $durations,
        /** A trial plan's length in days. */
        public ?int $durationDays,
        public bool $allowsCustom,
        public ?PlanOptionDiscountData $discount,
    ) {}

    public static function forPlan(SubscriptionPlan $plan, ?DiscountSubscriptionPlan $discount): self
    {
        $durations = [];

        if ($plan->has_1_month) {
            $durations[] = 1;
        }

        if ($plan->has_12_month) {
            $durations[] = 12;
        }

        return new self(
            id: EncryptedId::encode((int) $plan->id),
            name: self::planName($plan),
            price: (float) $plan->price,
            durations: $durations,
            durationDays: $plan->duration_days !== null && (int) $plan->duration_days > 0 ? (int) $plan->duration_days : null,
            allowsCustom: SubscriptionPlanPricing::supportsCustomTerms($plan),
            discount: $discount === null ? null : self::discount($discount),
        );
    }

    public static function planName(SubscriptionPlan $plan): string
    {
        return SubscriptionPlanName::tryFrom((string) $plan->name)?->label() ?? ucfirst((string) $plan->name);
    }

    private static function discount(DiscountSubscriptionPlan $discount): PlanOptionDiscountData
    {
        $isPercentage = $discount->discount_type === DiscountType::Percentage;
        $value = (float) $discount->discount_value;
        $durations = array_values(array_filter(
            SubscriptionPlanPricing::billingPeriodMonths(),
            static fn (int $months): bool => SubscriptionPlanPricing::discountAppliesToPeriod($discount, $months),
        ));
        $label = $isPercentage ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%' : PlatformMoney::format($value);

        return new PlanOptionDiscountData(
            type: $isPercentage ? 'percentage' : 'fixed',
            value: $value,
            label: $label.' off',
            desc: $label.' off'.($discount->expiry_date !== null ? ' · valid until '.$discount->expiry_date->format('Y-m-d') : ''),
            durations: $durations,
            durationsLabel: self::durationsLabel($durations),
        );
    }

    /** @param  list<int>  $months */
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
