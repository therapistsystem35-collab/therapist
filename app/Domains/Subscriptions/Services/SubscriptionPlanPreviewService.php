<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use Illuminate\Database\Eloquent\Collection;

class SubscriptionPlanPreviewService
{
    public function __construct(
        private readonly ISubscriptionPlanRepository $planRepository,
        private readonly IDiscountSubscriptionPlanRepository $discountRepository,
    ) {}

    /**
     * @return array{
     *     periods: list<int>,
     *     plans: list<array<string, mixed>>
     * }
     */
    public function buildPreviewPayload(?bool $activeOnly = true, bool $excludeZeroPrice = false): array
    {
        $plans = $this->planRepository->listAll($activeOnly)
            ->reject(fn (SubscriptionPlan $plan): bool => (bool) $plan->is_free_trial);

        if ($excludeZeroPrice) {
            $plans = $plans->filter(
                fn (SubscriptionPlan $plan): bool => (float) $plan->price > 0,
            );
        }

        $plans = $this->sortPlansForPublicTierDisplay($plans);

        return [
            'periods' => SubscriptionPlanPricing::billingPeriodMonths(),
            'plans' => $plans
                ->map(fn (SubscriptionPlan $plan): array => $this->buildPlanCard($plan))
                ->values()
                ->all(),
        ];
    }

    /**
     * Paid tiers first (lowest price first), contact/custom plans last.
     *
     * @param  Collection<int, SubscriptionPlan>  $plans
     * @return Collection<int, SubscriptionPlan>
     */
    private function sortPlansForPublicTierDisplay(Collection $plans): Collection
    {
        return $plans
            ->sortBy(static fn (SubscriptionPlan $plan): array => [
                (float) $plan->price <= 0 ? 1 : 0,
                (float) $plan->price > 0 ? (float) $plan->price : PHP_FLOAT_MAX,
                (int) $plan->id,
            ])
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPlanCard(SubscriptionPlan $plan): array
    {
        $activeDiscount = $this->discountRepository->findActiveForPlan((int) $plan->id);
        $periodPricing = [];

        foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
            $periodPricing[(string) $months] = $this->buildPeriodPricing($plan, $months, $activeDiscount);
        }

        return [
            'id' => (int) $plan->id,
            'name' => (string) $plan->name,
            'desc' => (string) ($plan->desc ?? ''),
            'monthly_price' => (float) $plan->price,
            'monthly_price_label' => SubscriptionPlanPricing::formatMoney((float) $plan->price),
            'max_patients' => (int) $plan->max_patients,
            'max_storage_mb' => (int) $plan->max_storage_mb,
            'max_storage_label' => SubscriptionPlanPricing::formatStorage((int) $plan->max_storage_mb),
            'is_active' => (bool) $plan->is_active,
            'active_discount' => $this->formatActiveDiscount($activeDiscount, $plan),
            'periods' => $periodPricing,
        ];
    }

    /**
     * @return array{
     *     label: string,
     *     expiry_date: string|null,
     *     expiry_label: string,
     *     periods: list<int>,
     *     periods_label: string,
     * }|null
     */
    private function formatActiveDiscount(?DiscountSubscriptionPlan $discount, SubscriptionPlan $plan): ?array
    {
        if ($discount === null || ! SubscriptionPlanPricing::isDiscountCurrentlyValid($discount)) {
            return null;
        }

        $periods = [];

        foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
            if (SubscriptionPlanPricing::discountAppliesToPeriod($discount, $months)) {
                $periods[] = $months;
            }
        }

        if ($periods === []) {
            foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
                if (SubscriptionPlanPricing::planSupportsPeriod($plan, $months)) {
                    $periods[] = $months;
                }
            }
        }

        if ($periods === []) {
            return null;
        }

        return [
            'label' => SubscriptionPlanPricing::formatDiscountLabel($discount),
            'expiry_date' => $discount->expiry_date?->format('Y-m-d'),
            'expiry_label' => $discount->expiry_date !== null
                ? 'Valid until '.$discount->expiry_date->format('M j, Y')
                : 'No expiry date',
            'periods' => $periods,
            'periods_label' => $this->formatDiscountPeriodsLabel($periods),
        ];
    }

    /**
     * @param  list<int>  $months
     */
    private function formatDiscountPeriodsLabel(array $months): string
    {
        $labels = array_map(
            static fn (int $value): string => SubscriptionPlanPricing::periodLabel($value),
            $months,
        );

        if (count($labels) === 1) {
            return $labels[0];
        }

        $last = array_pop($labels);

        return implode(', ', $labels).' & '.$last;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPeriodPricing(
        SubscriptionPlan $plan,
        int $months,
        ?DiscountSubscriptionPlan $activeDiscount,
    ): array {
        $available = SubscriptionPlanPricing::planSupportsPeriod($plan, $months);
        $baseTotal = round((float) $plan->price * $months, 2);
        $applicableDiscount = $this->resolveDiscountForPeriod($activeDiscount, $months);
        $discountedTotal = SubscriptionPlanPricing::computeTotal((float) $plan->price, $months, $applicableDiscount);
        $hasDiscount = $applicableDiscount !== null && $discountedTotal < $baseTotal;
        $baseDisplayTotal = $months === 12
            ? SubscriptionPlanPricing::monthlyEquivalent($baseTotal, $months)
            : $baseTotal;
        $discountedDisplayTotal = $months === 12
            ? SubscriptionPlanPricing::monthlyEquivalent($discountedTotal, $months)
            : $discountedTotal;

        $discountPayload = null;
        if ($hasDiscount && $applicableDiscount !== null) {
            $discountPayload = [
                'label' => SubscriptionPlanPricing::formatDiscountLabel($applicableDiscount),
                'expiry_date' => $applicableDiscount->expiry_date?->format('Y-m-d'),
                'expiry_label' => $applicableDiscount->expiry_date !== null
                    ? 'Valid until '.$applicableDiscount->expiry_date->format('M j, Y')
                    : 'No expiry date',
            ];
        }

        return [
            'available' => $available,
            'months' => $months,
            'period_label' => SubscriptionPlanPricing::periodLabel($months),
            'base_total' => $baseTotal,
            'base_total_label' => SubscriptionPlanPricing::formatMoney($baseTotal),
            'base_display_total' => $baseDisplayTotal,
            'base_display_label' => SubscriptionPlanPricing::formatMoney($baseDisplayTotal),
            'discounted_total' => $discountedTotal,
            'discounted_total_label' => SubscriptionPlanPricing::formatMoney($discountedTotal),
            'discounted_display_total' => $discountedDisplayTotal,
            'discounted_display_label' => SubscriptionPlanPricing::formatMoney($discountedDisplayTotal),
            'supporting_price_label' => $months === 12
                ? 'billed annually · '.SubscriptionPlanPricing::formatMoney($discountedTotal)
                : '',
            'has_discount' => $hasDiscount,
            'discount' => $discountPayload,
        ];
    }

    private function resolveDiscountForPeriod(?DiscountSubscriptionPlan $discount, int $months): ?DiscountSubscriptionPlan
    {
        if ($discount === null) {
            return null;
        }

        if (! SubscriptionPlanPricing::isDiscountCurrentlyValid($discount)) {
            return null;
        }

        if (! SubscriptionPlanPricing::discountAppliesToPeriod($discount, $months)) {
            return null;
        }

        return $discount;
    }
}
