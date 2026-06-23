<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Models\Subscription;

final class AssignManualDaysToTherapistAction
{
    public function __construct(
        private readonly ITherapistSubscriptionAssignmentService $assignmentService,
    ) {}

    public function execute(AssignManualDaysSubscriptionData $data): Subscription
    {
        return $this->assignmentService->assignManualDays($data);
    }
}
