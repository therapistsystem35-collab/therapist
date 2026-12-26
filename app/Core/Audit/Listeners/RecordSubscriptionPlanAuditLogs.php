<?php

declare(strict_types=1);

namespace App\Core\Audit\Listeners;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Subscriptions\Events\SubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\SubscriptionPlanDeleted;
use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanAuditSerializer;

final class RecordSubscriptionPlanAuditLogs
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function handleCreated(SubscriptionPlanCreated $event): void
    {
        $plan = $event->plan;

        $this->auditLogService->log(
            AuditAction::SubscriptionPlanCreated,
            $plan,
            null,
            [],
            SubscriptionPlanAuditSerializer::serialize($plan),
        );
    }

    public function handleUpdated(SubscriptionPlanUpdated $event): void
    {
        $this->auditLogService->log(
            AuditAction::SubscriptionPlanUpdated,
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
            AuditAction::SubscriptionPlanDeleted,
            null,
            null,
            $event->deletedAttributes,
            [],
            SubscriptionPlan::class,
            $event->subscriptionPlanId,
        );
    }
}
