<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysResult;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\PlanDurationTokenParser;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use DomainException;
use Throwable;

/**
 * Admin TherapistDetails plan assign: duration/pricing checks → plan Action → optional extra days.
 * Partial success (plan OK, extra days fail) is returned on the Result — Page owns notifications.
 */
final class AssignPlanSubscriptionWithOptionalExtraDaysAction
{
    public function __construct(
        private readonly DiscountSubscriptionPlanRepository $discounts,
        private readonly TherapistSubscriptionAssignmentService $assignmentService,
    ) {}

    public function execute(
        AssignPlanSubscriptionWithOptionalExtraDaysData $data,
    ): AssignPlanSubscriptionWithOptionalExtraDaysResult {
        $form = $data->formData;
        $planId = (int) ($form['plan_id'] ?? 0);
        $plan = SubscriptionPlanModel::query()->find($planId);

        if ($plan === null || ! $plan->is_active) {
            return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure('Selected plan is invalid.');
        }

        $token = PlanDurationTokenParser::parse((string) ($form['duration_months'] ?? ''));
        $durationMonths = $token->durationMonths;
        $durationDays = $token->durationDays;
        $customDurationMonths = $token->customDurationMonths;
        $customDiscountPercent = null;

        if ($customDurationMonths !== null) {
            if (! SubscriptionPlanPricing::supportsCustomTerms($plan)) {
                return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                    'Custom terms are not available for this plan.',
                );
            }

            if (! SubscriptionPlanPricing::isValidCustomMonths($customDurationMonths)) {
                return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                    'Custom duration must be between 1 and 12 months.',
                );
            }

            $customDiscountPercent = round((float) ($form['custom_discount_percent'] ?? 0), 2);

            if (! SubscriptionPlanPricing::isValidCustomPercent($customDiscountPercent)) {
                return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                    'Custom discount must be between 0 and 100 percent.',
                );
            }

            // Custom terms carry their own discount — the catalog toggle never applies.
            $form['include_discount'] = '0';
            $form['discount_id'] = '';
        } elseif ($durationDays !== null && $durationDays > 0) {
            if ((int) ($plan->duration_days ?? 0) !== $durationDays) {
                return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                    'The selected duration is not available for this plan.',
                );
            }
        } elseif ($durationMonths !== null && $durationMonths > 0) {
            if (! SubscriptionPlanPricing::planSupportsPeriod($plan, $durationMonths)) {
                return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                    'The selected duration is not available for this plan.',
                );
            }
        } else {
            return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                'Please select a subscription duration.',
            );
        }

        $discountId = null;
        $includeDiscount = in_array((string) ($form['include_discount'] ?? '0'), ['1', 'true'], true);

        if ($includeDiscount) {
            if ($durationDays !== null) {
                return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                    'Discounts apply to month billing periods only.',
                );
            }

            $eligibleDiscount = $this->discounts->findActiveForPlan($planId);

            if ($eligibleDiscount === null) {
                return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                    'No active discount is available for this plan.',
                );
            }

            if (! SubscriptionPlanPricing::discountAppliesToPeriod($eligibleDiscount, $durationMonths)) {
                return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                    'The active discount does not apply to the selected duration.',
                );
            }

            $discountId = (int) $eligibleDiscount->id;
        }

        $planAssignmentData = new AssignPlanSubscriptionData(
            therapistProfileId: $data->therapistProfileId,
            therapistUserId: $data->therapistUserId,
            planId: $planId,
            durationMonths: $durationMonths,
            durationDays: $durationDays,
            discountId: $discountId,
            customDurationMonths: $customDurationMonths,
            customDiscountPercent: $customDiscountPercent,
        );

        try {
            $this->assignmentService->assignPlan($planAssignmentData);
        } catch (Throwable $throwable) {
            report($throwable);

            return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure(
                $throwable instanceof DomainException
                    ? $throwable->getMessage()
                    : 'Could not assign the subscription. Please try again.',
            );
        }

        $extraDaysFailed = false;
        $extraDaysData = $this->resolveOptionalExtraDaysData(
            $planAssignmentData,
            $form,
        );

        if ($extraDaysData !== null) {
            try {
                $this->assignmentService->assignManualDays($extraDaysData);
            } catch (Throwable $throwable) {
                report($throwable);
                $extraDaysFailed = true;
            }
        }

        return AssignPlanSubscriptionWithOptionalExtraDaysResult::success($extraDaysFailed);
    }

    /**
     * @param  array<string, mixed>  $formData
     */
    private function resolveOptionalExtraDaysData(
        AssignPlanSubscriptionData $planData,
        array $formData,
    ): ?AssignManualDaysSubscriptionData {
        $rawDays = $formData['extra_days'] ?? null;

        if ($rawDays === null || $rawDays === '') {
            return null;
        }

        $days = (int) $rawDays;

        if ($days <= 0) {
            return null;
        }

        $rawNotes = $formData['extra_days_notes'] ?? null;
        $notes = is_string($rawNotes) ? trim($rawNotes) : null;

        return new AssignManualDaysSubscriptionData(
            therapistProfileId: $planData->therapistProfileId,
            therapistUserId: $planData->therapistUserId,
            days: $days,
            notes: ($notes !== null && $notes !== '') ? $notes : null,
            source: AddValidityDaySource::PlanExtraDays,
        );
    }
}
