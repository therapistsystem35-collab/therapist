<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Events\SubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\SubscriptionPlanDeleted;
use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Services\ISubscriptionPlanService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanAuditSerializer;
use Illuminate\Support\Facades\Event;
use LogicException;

class SubscriptionPlanService implements ISubscriptionPlanService
{
    public function __construct(
        private readonly ISubscriptionPlanRepository $planRepository,
    ) {}

    public function createPlan(CreateSubscriptionPlanDTO $dto): SubscriptionPlan
    {
        $data = $dto->toArray();
        $data['sort_order'] = $this->resolvedSortOrder($dto->sortOrder, null);

        $plan = $this->planRepository->create($data);

        Event::dispatch(new SubscriptionPlanCreated($plan));

        return $plan;
    }

    public function updatePlan(int $planId, UpdateSubscriptionPlanDTO $dto): SubscriptionPlan
    {
        $plan = $this->planRepository->findById($planId);

        $previousSnapshot = SubscriptionPlanAuditSerializer::serialize($plan);

        $data = $dto->toArray();
        $data['sort_order'] = $this->resolvedSortOrder($dto->sortOrder, $planId);

        $updated = $this->planRepository->update($plan, $data);

        Event::dispatch(new SubscriptionPlanUpdated(
            (int) $updated->getKey(),
            $previousSnapshot,
            SubscriptionPlanAuditSerializer::serialize($updated),
        ));

        return $updated;
    }

    public function deletePlan(int $planId): void
    {
        $plan = $this->planRepository->findById($planId);

        if ($this->planRepository->countSubscriptionsForPlan($planId) > 0) {
            throw SubscriptionPlanCannotBeDeleted::subscriptionsStillLinked();
        }

        $snapshot = SubscriptionPlanAuditSerializer::serialize($plan);
        $id = (int) $plan->getKey();

        $this->planRepository->delete($plan);

        Event::dispatch(new SubscriptionPlanDeleted($id, $snapshot));
    }

    /**
     * If the requested sort order is already used by another plan, assign the
     * smallest integer in [0, max] that is unused.
     *
     * @param  ?int  $excludeSubscriptionPlanId  Plan being updated (ignored when counting occupancy).
     */
    private function resolvedSortOrder(int $requestedSortOrder, ?int $excludeSubscriptionPlanId): int
    {
        $max = (int) config('subscriptions.plan_sort_order_max', 99);
        $requestedSortOrder = max(0, min($requestedSortOrder, $max));

        $occupied = $this->planRepository->occupiedSortOrders($excludeSubscriptionPlanId);
        $occupiedLookup = array_fill_keys($occupied, true);

        if (! isset($occupiedLookup[$requestedSortOrder])) {
            return $requestedSortOrder;
        }

        for ($slot = 0; $slot <= $max; $slot++) {
            if (! isset($occupiedLookup[$slot])) {
                return $slot;
            }
        }

        throw new LogicException('No available subscription plan sort_order slots.');
    }
}
