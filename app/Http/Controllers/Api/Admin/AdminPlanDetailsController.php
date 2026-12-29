<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\DTO\CreateDiscountSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Requests\AdminSubscriptionPlanRules;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Support\PlanDiscountActivation;
use App\Http\Data\Admin\SubscriptionPlans\SubscriptionPlanDetailsData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Admin plan details: limits, subscriptions, and discounts.
 */
final class AdminPlanDetailsController
{
    public function show(string $plan, Request $request, SubscriptionPlanRepository $plans, DiscountSubscriptionPlanRepository $discounts): JsonResponse
    {
        $record = $this->plan($plan, $plans);
        Gate::authorize('view', $record);

        $filters = $request->validate(AdminSubscriptionPlanRules::detailFilters());
        $planId = (int) $record->id;

        return new JsonResponse(['data' => SubscriptionPlanDetailsData::forPlan(
            $record,
            subscriptions: $plans->paginateSubscriptions($planId, 25, (int) ($filters['subscriptions_page'] ?? 1)),
            discounts: $discounts->listForPlan($planId, [
                'type' => (string) ($filters['type'] ?? 'all'),
                'status' => (string) ($filters['status'] ?? 'all'),
            ]),
            discountTotal: $discounts->countForPlan($planId),
            hasActiveDiscount: $discounts->hasActiveDiscount($planId),
            canDelete: $plans->countSubscriptionsForPlan($planId) === 0,
        )]);
    }

    public function destroy(string $plan, SubscriptionPlanRepository $plans, SubscriptionPlanService $service): JsonResponse
    {
        $record = $this->plan($plan, $plans);
        Gate::authorize('delete', $record);

        try {
            $service->deletePlan((int) $record->id);
        } catch (SubscriptionPlanCannotBeDeleted $exception) {
            throw ValidationException::withMessages(['plan' => $exception->getMessage()]);
        }

        return MutationResultResource::deleted();
    }

    public function storeDiscount(Request $request, string $plan, SubscriptionPlanRepository $plans, DiscountSubscriptionPlanRepository $discounts, PlanDiscountActivation $activation): JsonResponse
    {
        $record = $this->plan($plan, $plans);
        Gate::authorize('update', $record);
        $validated = $this->validatedDiscount($request, (float) $record->price);
        $block = $activation->creationBlock((int) $record->id);

        if ($block !== null) {
            throw ValidationException::withMessages([
                'is_active' => $block,
            ]);
        }

        $created = $discounts->create(CreateDiscountSubscriptionPlanDTO::fromArray(array_merge(
            $validated,
            ['subscription_plan_id' => (int) $record->id],
        ))->toArray());

        return MutationResultResource::created((int) $created->id);
    }

    public function updateDiscount(Request $request, string $plan, string $discount, SubscriptionPlanRepository $plans, DiscountSubscriptionPlanRepository $discounts, PlanDiscountActivation $activation): JsonResponse
    {
        $record = $this->plan($plan, $plans);
        Gate::authorize('update', $record);
        $row = $discounts->findById(EncryptedId::decode($discount));
        abort_unless((int) $row->subscription_plan_id === (int) $record->id, 404);

        $validated = $request->validate(AdminSubscriptionPlanRules::discountToggle());
        $active = (bool) $validated['is_active'];

        if ($active) {
            $block = $activation->activationBlock((int) $record->id, $row);

            if ($block !== null) {
                throw ValidationException::withMessages([
                    'is_active' => $block,
                ]);
            }
        }

        $discounts->update($row, ['is_active' => $active]);

        return MutationResultResource::updated();
    }

    private function plan(string $plan, SubscriptionPlanRepository $plans): SubscriptionPlan
    {
        // Filament linked plans by plain id (`?plan_id=3`), so an admin bookmark still opens.
        $record = $plans->find(ctype_digit($plan) ? (int) $plan : EncryptedId::decode($plan));
        abort_if($record === null, 404);

        return $record;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedDiscount(Request $request, float $planPrice): array
    {
        $type = (string) ($request->input('discount_type') ?? DiscountType::Percentage->value);
        $validated = $request->validate(
            AdminSubscriptionPlanRules::discount($type, $planPrice),
            AdminSubscriptionPlanRules::discountMessages($type, $planPrice),
        );

        if (! ($validated['has_1_month'] ?? false) && ! ($validated['has_12_month'] ?? false)) {
            throw ValidationException::withMessages([
                'has_1_month' => 'Select at least one billing period for this discount.',
            ]);
        }

        return $validated;
    }
}
