<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Models\Subscription;

final class AssignPlanSubscriptionToTherapistAction
{
    public function __construct(
        private readonly ITherapistSubscriptionAssignmentService $assignmentService,
    ) {}

    public function execute(AssignPlanSubscriptionData $data): Subscription
    {
        return $this->assignmentService->assignPlan($data);
    }

    /**
     * Build a manual-days DTO when optional extra days were provided on the plan form.
     * Returns null when the field is blank or not a positive integer — callers must skip.
     *
     * @param  array<string, mixed>  $formData
     */
    public function resolveOptionalExtraDaysData(
        AssignPlanSubscriptionData $planData,
        array $formData,
    ): ?AssignManualDaysSubscriptionData
    {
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
        );
    }
}
