<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\DTO\CreateDiscountSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Support\PlanDiscountActivation;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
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
        $display = $record;
        $subscriptionPage = $plans->paginateSubscriptions((int) $display->id, 25, (int) ($filters['subscriptions_page'] ?? 1));
        $rows = $discounts->listForPlan((int) $record->id, [
            'type' => (string) ($filters['type'] ?? 'all'),
            'status' => (string) ($filters['status'] ?? 'all'),
        ]);
        $edit = SubscriptionPlanFormMapper::planToRowPayload($display);
        unset($edit['id']);

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $display->id),
                'name' => (string) $display->name,
                'price_label' => $this->money((float) $display->price),
                'is_active' => (bool) $display->is_active,
                'max_patients' => (int) $display->max_patients,
                'storage_label' => $this->storageLabel((int) $display->max_storage_mb),
                'billing_periods' => $this->billingPeriods($display),
                'desc' => (string) ($display->desc ?? ''),
                'can_delete' => $plans->countSubscriptionsForPlan((int) $display->id) === 0,
                'edit' => $edit,
                'subscriptions' => collect($subscriptionPage->items())
                    ->map(fn (Subscription $subscription): array => $this->subscriptionRow($subscription))
                    ->values()
                    ->all(),
                'discounts' => $rows->map(fn (DiscountSubscriptionPlan $discount): array => $this->discountRow($discount))->values()->all(),
                'meta' => [
                    'discount_total' => $discounts->countForPlan((int) $display->id),
                    'has_active_discount' => $discounts->hasActiveDiscount((int) $display->id),
                    'discount_types' => collect(DiscountType::cases())->map(static fn (DiscountType $type): array => [
                        'value' => $type->value,
                        'label' => $type->label(),
                    ])->all(),
                    'subscriptions' => [
                        'total' => $subscriptionPage->total(),
                        'per_page' => $subscriptionPage->perPage(),
                        'current_page' => $subscriptionPage->currentPage(),
                        'has_more' => $subscriptionPage->hasMorePages(),
                    ],
                ],
            ],
        ]);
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

        return response()->json(['data' => ['deleted' => true]]);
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

        return response()->json(['data' => ['id' => EncryptedId::encode((int) $created->id)]], 201);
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

        return response()->json(['data' => ['updated' => true]]);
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
            : 'The fixed amount cannot exceed the plan price ($'.$this->plainMoney($planPrice).').';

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

    /**
     * @return array<string, mixed>
     */
    private function subscriptionRow(Subscription $subscription): array
    {
        $name = $subscription->therapist?->fullName() ?? '';
        $email = (string) ($subscription->therapist?->email ?? '');
        $planName = $subscription->plan?->name
            ?? (is_array($subscription->plan_json) ? ($subscription->plan_json['name'] ?? '') : '');

        return [
            'therapist_name' => $name !== '' ? $name : '—',
            'therapist_email' => $email !== '' ? $email : '—',
            'plan_name' => $planName !== '' ? (string) $planName : '—',
            'total_price' => $this->money((float) $subscription->total_price),
            'discount' => $this->discountSnapshot(is_array($subscription->discount_json) ? $subscription->discount_json : null),
            'created_at' => $subscription->created_at?->format('Y-m-d H:i') ?? '—',
            'cancelled_at' => $subscription->cancelled_at?->format('Y-m-d H:i') ?? '—',
            'notes' => ($subscription->notes !== null && $subscription->notes !== '') ? (string) $subscription->notes : '—',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function discountRow(DiscountSubscriptionPlan $discount): array
    {
        $type = $discount->discount_type instanceof DiscountType
            ? $discount->discount_type
            : DiscountType::tryFrom((string) $discount->discount_type);
        $value = (float) $discount->discount_value;
        $periods = array_values(array_filter([
            $discount->has_1_month ? '1 month' : null,
            $discount->has_12_month ? '12 months' : null,
        ]));

        return [
            'id' => EncryptedId::encode((int) $discount->getKey()),
            'type' => $type?->value ?? (string) $discount->discount_type,
            'type_label' => $type?->label() ?? (string) $discount->discount_type,
            'value' => $type === DiscountType::Percentage
                ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%'
                : $this->money($value),
            'is_active' => (bool) $discount->is_active,
            'status_label' => $discount->is_active ? 'Active' : 'Inactive',
            'billing_periods' => $periods !== [] ? implode(', ', $periods) : 'None selected',
            'expiry_date' => $discount->expiry_date?->format('Y-m-d') ?? 'No expiry',
            'is_expired' => PlanDiscountActivation::isExpired($discount),
            'created_at' => $discount->created_at?->format('Y-m-d H:i') ?? '—',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    private function discountSnapshot(?array $snapshot): string
    {
        if ($snapshot === null || $snapshot === []) {
            return 'None';
        }

        $value = (float) ($snapshot['discount_value'] ?? 0);

        if (($snapshot['discount_type'] ?? null) === 'percentage') {
            return rtrim(rtrim(number_format($value, 2), '0'), '.').'%';
        }

        return $this->money($value);
    }

    private function billingPeriods(SubscriptionPlan $plan): string
    {
        $periods = array_values(array_filter([
            $plan->has_1_month ? '1 month' : null,
            $plan->has_12_month ? '12 months' : null,
            $plan->duration_days !== null && (int) $plan->duration_days > 0 ? ((int) $plan->duration_days).' days' : null,
        ]));

        return $periods !== [] ? implode(', ', $periods) : 'None selected';
    }

    private function money(float $amount): string
    {
        return '$'.$this->plainMoney($amount);
    }

    private function plainMoney(float $amount): string
    {
        return $amount === floor($amount) ? number_format($amount, 0) : number_format($amount, 2);
    }

    private function storageLabel(int $mb): string
    {
        if ($mb >= 1024) {
            $gb = $mb / 1024;

            return ($gb === floor($gb) ? (string) (int) $gb : number_format($gb, 1)).' GB';
        }

        return $mb.' MB';
    }
}
