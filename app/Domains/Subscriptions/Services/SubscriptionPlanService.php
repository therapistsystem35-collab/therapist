<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\PublicSubscriptionPlanData;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Events\SubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\SubscriptionPlanDeleted;
use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Services\ISubscriptionPlanService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanAuditSerializer;
use App\Domains\Subscriptions\Support\SubscriptionPlanFieldGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class SubscriptionPlanService implements ISubscriptionPlanService
{
    public function __construct(
        private readonly ISubscriptionPlanRepository $planRepository,
        private readonly IDiscountSubscriptionPlanRepository $discountRepository,
        private readonly SubscriptionPlanFieldGuard $fieldGuard,
    ) {}

    public function createPlan(CreateSubscriptionPlanDTO $dto): SubscriptionPlan
    {
        $this->fieldGuard->assertValidCreate($dto);

        $plan = $this->planRepository->create($dto->toArray());

        Event::dispatch(new SubscriptionPlanCreated($plan));

        return $plan;
    }

    public function updatePlan(int $planId, UpdateSubscriptionPlanDTO $dto): SubscriptionPlan
    {
        $plan = $this->planRepository->findById($planId);

        $this->fieldGuard->assertValidUpdate($dto, $planId);

        $previousSnapshot = SubscriptionPlanAuditSerializer::serialize($plan);

        $updated = $this->planRepository->update($plan, $dto->toArray());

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

        DB::transaction(function () use ($plan, $planId): void {
            $this->discountRepository->deleteAllForPlan($planId);
            $this->planRepository->delete($plan);
        });

        Event::dispatch(new SubscriptionPlanDeleted($id, $snapshot));
    }

    public function listPubliclyAvailablePlans(): array
    {
        return $this->planRepository
            ->listActiveForPublicDisplay()
            ->map(
                static fn (SubscriptionPlan $plan): PublicSubscriptionPlanData => PublicSubscriptionPlanData::fromModel($plan),
            )
            ->values()
            ->all();
    }
}
