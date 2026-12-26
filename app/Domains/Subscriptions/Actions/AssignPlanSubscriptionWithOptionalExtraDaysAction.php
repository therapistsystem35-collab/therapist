<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysResult;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Exceptions\PlanTermsException;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\SelectedPlanTermsResolver;
use DomainException;
use Throwable;

/**
 * Admin TherapistDetails plan assign: duration/pricing checks → plan Action → optional extra days.
 * Partial success (plan OK, extra days fail) is returned on the Result — Page owns notifications.
 */
final class AssignPlanSubscriptionWithOptionalExtraDaysAction
{
    public function __construct(
        private readonly SelectedPlanTermsResolver $terms,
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

        try {
            $terms = $this->terms->resolve($plan, $form);
        } catch (PlanTermsException $exception) {
            return AssignPlanSubscriptionWithOptionalExtraDaysResult::failure($exception->getMessage());
        }

        $planAssignmentData = new AssignPlanSubscriptionData(
            therapistProfileId: $data->therapistProfileId,
            therapistUserId: $data->therapistUserId,
            planId: $planId,
            durationMonths: $terms->durationMonths,
            durationDays: $terms->durationDays,
            discountId: $terms->discountId,
            customDurationMonths: $terms->customDurationMonths,
            customDiscountPercent: $terms->customDiscountPercent,
            keepRemainingDays: (bool) ($form['keep_remaining_days'] ?? false),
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
