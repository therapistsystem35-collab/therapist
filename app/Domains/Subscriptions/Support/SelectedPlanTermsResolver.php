<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\DTO\SelectedPlanTerms;
use App\Domains\Subscriptions\Exceptions\PlanTermsException;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;

/**
 * One plan-term decision for admin therapist create and plan assignment.
 * Callers own notifications; this class only accepts or rejects the selection.
 */
final class SelectedPlanTermsResolver
{
    public function __construct(
        private readonly DiscountSubscriptionPlanRepository $discounts,
    ) {}

    /**
     * @param  array<string, mixed>  $form
     */
    public function resolve(SubscriptionPlan $plan, array $form): SelectedPlanTerms
    {
        $token = PlanDurationTokenParser::parse((string) ($form['duration_months'] ?? ''));
        $durationMonths = $token->durationMonths;
        $durationDays = $token->durationDays;
        $customDurationMonths = $token->customDurationMonths;
        $customDiscountPercent = null;

        if ($customDurationMonths !== null) {
            if (! SubscriptionPlanPricing::supportsCustomTerms($plan)) {
                throw new PlanTermsException('duration_months', 'Custom terms are not available for this plan.');
            }

            if (! SubscriptionPlanPricing::isValidCustomMonths($customDurationMonths)) {
                throw new PlanTermsException('duration_months', 'Custom duration must be between 1 and 12 months.');
            }

            $customDiscountPercent = round((float) ($form['custom_discount_percent'] ?? 0), 2);

            if (! SubscriptionPlanPricing::isValidCustomPercent($customDiscountPercent)) {
                throw new PlanTermsException('custom_discount_percent', 'Custom discount must be between 0 and 100 percent.');
            }
        } elseif ($durationDays !== null && $durationDays > 0) {
            if ((int) ($plan->duration_days ?? 0) !== $durationDays) {
                throw new PlanTermsException('duration_months', 'The selected duration is not available for this plan.');
            }
        } elseif ($durationMonths !== null && $durationMonths > 0) {
            if (! SubscriptionPlanPricing::planSupportsPeriod($plan, $durationMonths)) {
                throw new PlanTermsException('duration_months', 'The selected duration is not available for this plan.');
            }
        } else {
            throw new PlanTermsException('duration_months', 'Please select a subscription duration.');
        }

        $discountId = null;
        $includeDiscount = $customDurationMonths === null
            && in_array((string) ($form['include_discount'] ?? '0'), ['1', 'true'], true);

        if ($includeDiscount) {
            if ($durationDays !== null || $durationMonths === null) {
                throw new PlanTermsException('include_discount', 'Discounts apply to month billing periods only.');
            }

            $eligibleDiscount = $this->discounts->findActiveForPlan((int) $plan->id);

            if ($eligibleDiscount === null) {
                throw new PlanTermsException('include_discount', 'No active discount is available for this plan.');
            }

            if (! SubscriptionPlanPricing::discountAppliesToPeriod($eligibleDiscount, $durationMonths)) {
                throw new PlanTermsException('include_discount', 'The active discount does not apply to the selected duration.');
            }

            $discountId = (int) $eligibleDiscount->id;
        }

        return new SelectedPlanTerms(
            durationMonths: $durationMonths,
            durationDays: $durationDays,
            customDurationMonths: $customDurationMonths,
            customDiscountPercent: $customDiscountPercent,
            discountId: $discountId,
        );
    }

    /**
     * Write the resolved discount back onto a create-therapist form array.
     *
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    public function apply(SubscriptionPlan $plan, array $form): array
    {
        $terms = $this->resolve($plan, $form);
        $form['discount_id'] = $terms->discountId !== null ? (string) $terms->discountId : '';

        if ($terms->customDurationMonths !== null) {
            $form['include_discount'] = '0';
            $form['custom_discount_percent'] = $terms->customDiscountPercent;
        }

        return $form;
    }
}
