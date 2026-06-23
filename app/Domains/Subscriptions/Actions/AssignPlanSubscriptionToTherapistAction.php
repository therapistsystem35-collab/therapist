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
}
