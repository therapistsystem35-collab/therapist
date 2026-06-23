<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Models\Subscription;

interface ITherapistSubscriptionAssignmentService
{
    public function assignPlan(AssignPlanSubscriptionData $data): Subscription;

    public function assignManualDays(AssignManualDaysSubscriptionData $data): Subscription;
}
