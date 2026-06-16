<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Listeners;

use App\Domains\Subscriptions\Events\SubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\SubscriptionPlanDeleted;
use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanAuditSerializer;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class RecordSubscriptionPlanAuditLogs
{
    private const ACTION_CREATED = 'subscription_plan.created';

    private const ACTION_UPDATED = 'subscription_plan.updated';

    private const ACTION_DELETED = 'subscription_plan.deleted';

    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handleCreated(SubscriptionPlanCreated $event): void
    {
        $plan = $event->plan;

        $this->auditLogService->log(
            self::ACTION_CREATED,
            $plan,
            null,
            [],
            SubscriptionPlanAuditSerializer::serialize($plan),
        );
    }

    public function handleUpdated(SubscriptionPlanUpdated $event): void
    {
        $this->auditLogService->log(
            self::ACTION_UPDATED,
            null,
            null,
            $event->previousAttributes,
            $event->currentAttributes,
            SubscriptionPlan::class,
            $event->subscriptionPlanId,
        );
    }

    public function handleDeleted(SubscriptionPlanDeleted $event): void
    {
        $this->auditLogService->log(
            self::ACTION_DELETED,
            null,
            null,
            $event->deletedAttributes,
            [],
            SubscriptionPlan::class,
            $event->subscriptionPlanId,
        );
    }
}
