<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;

/**
 * The TherapistPlanChanged audit row written when an admin creates a therapist on a plan or moves
 * them to another one. Nothing is written when the plan did not change.
 */
final class TherapistPlanChangeAudit
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function record(TherapistProfile $profile, ?int $oldPlanId, int $newPlanId): void
    {
        if ($oldPlanId !== null && $oldPlanId === $newPlanId) {
            return;
        }

        $oldValues = [];
        if ($oldPlanId !== null) {
            $oldPlan = SubscriptionPlan::query()->find($oldPlanId);
            $oldValues = [
                'plan_id' => $oldPlanId,
                'plan_name' => $oldPlan?->name,
            ];
        }

        $newPlan = SubscriptionPlan::query()->find($newPlanId);

        $this->auditLogService->log(
            AuditAction::TherapistPlanChanged,
            $profile,
            null,
            $oldValues,
            [
                'plan_id' => $newPlanId,
                'plan_name' => $newPlan?->name,
            ],
        );
    }
}
