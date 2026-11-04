<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\DTO\CreateDiscountSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Support\PlanDiscountActivation;
use App\Http\Resources\Admin\SubscriptionPlans\SubscriptionPlanDetailsResource;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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

        $filters = $request->validate([
            'type' => ['sometimes', 'string', 'in:all,percentage,fixed'],
            'status' => ['sometimes', 'string', 'in:all,active,inactive'],
            'subscriptions_page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $planId = (int) $record->id;

        return (new SubscriptionPlanDetailsResource(
            $record,
            subscriptions: $plans->paginateSubscriptions($planId, 25, (int) ($filters['subscriptions_page'] ?? 1)),
            discounts: $discounts->listForPlan($planId, [
                'type' => (string) ($filters['type'] ?? 'all'),
                'status' => (string) ($filters['status'] ?? 'all'),
            ]),
            discountTotal: $discounts->countForPlan($planId),
            hasActiveDiscount: $discounts->hasActiveDiscount($planId),
            canDelete: $plans->countSubscriptionsForPlan($planId) === 0,
        ))->response();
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

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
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
        $record = $plans->find(EncryptedId::decode($plan));
        abort_if($record === null, 404);

        return $record;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedDiscount(Request $request, float $planPrice): array
    {
        $isPercentage = ($request->input('discount_type') ?? 'percentage') === DiscountType::Percentage->value;
        $valueMax = $isPercentage ? 100 : min(100000, $planPrice);
        $maxMessage = $isPercentage
            ? 'The percentage cannot exceed 100.'
            : 'The fixed amount cannot exceed the plan price ('.SubscriptionPlanLabels::money($planPrice).').';

        $validated = $request->validate([
            'discount_type' => ['required', 'string', Rule::in(DiscountType::values())],
            'discount_value' => ['required', 'numeric', 'min:0.01', 'max:'.$valueMax],
            'is_active' => ['boolean'],
            'expiry_date' => ['nullable', 'date', 'after:today'],
            'has_1_month' => ['boolean'],
            'has_12_month' => ['boolean'],
        ], [
            'discount_type.required' => 'Choose a discount type.',
            'discount_value.required' => 'Enter a discount value.',
            'discount_value.min' => 'The discount value must be greater than zero.',
            'discount_value.max' => $maxMessage,
            'expiry_date.after' => 'The expiry date must be in the future.',
        ]);

        if (! ($validated['has_1_month'] ?? false) && ! ($validated['has_12_month'] ?? false)) {
            throw ValidationException::withMessages([
                'has_1_month' => 'Select at least one billing period for this discount.',
            ]);
        }

        return $validated;
    }
}
