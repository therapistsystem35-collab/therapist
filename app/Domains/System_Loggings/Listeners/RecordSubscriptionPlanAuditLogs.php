<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Listeners;

use App\Domains\Subscriptions\Events\SubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\SubscriptionPlanDeleted;
use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanAuditSerializer;
use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

final class RecordSubscriptionPlanAuditLogs
{
    private const ACTION_CREATED = 'subscription_plan.created';

    private const ACTION_UPDATED = 'subscription_plan.updated';

    private const ACTION_DELETED = 'subscription_plan.deleted';

    public function handleCreated(SubscriptionPlanCreated $event): void
    {
        $plan = $event->plan;

        AuditLog::query()->create(array_merge($this->requestContext(), [
            'action' => self::ACTION_CREATED,
            'entity_type' => SubscriptionPlan::class,
            'entity_id' => (int) $plan->getKey(),
            'old_values' => null,
            'new_values' => SubscriptionPlanAuditSerializer::serialize($plan),
        ]));
    }

    public function handleUpdated(SubscriptionPlanUpdated $event): void
    {
        AuditLog::query()->create(array_merge($this->requestContext(), [
            'action' => self::ACTION_UPDATED,
            'entity_type' => SubscriptionPlan::class,
            'entity_id' => $event->subscriptionPlanId,
            'old_values' => $event->previousAttributes,
            'new_values' => $event->currentAttributes,
        ]));
    }

    public function handleDeleted(SubscriptionPlanDeleted $event): void
    {
        AuditLog::query()->create(array_merge($this->requestContext(), [
            'action' => self::ACTION_DELETED,
            'entity_type' => SubscriptionPlan::class,
            'entity_id' => $event->subscriptionPlanId,
            'old_values' => $event->deletedAttributes,
            'new_values' => null,
        ]));
    }

    /**
     * @return array{user_id: ?int, ip_address: ?string, user_agent: ?string}
     */
    private function requestContext(): array
    {
        return [
            'user_id' => Auth::id() !== null ? (int) Auth::id() : null,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ];
    }
}
