<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use DomainException;
use Illuminate\Support\Facades\DB;

class TherapistSubscriptionAssignmentService implements ITherapistSubscriptionAssignmentService
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly ISubscriptionRepository $subscriptionRepository,
        private readonly IDiscountSubscriptionPlanRepository $discountRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function assignPlan(AssignPlanSubscriptionData $data): Subscription
    {
        $profile = $this->therapistRepository->findById($data->therapistProfileId);

        if ((int) $profile->user_id !== $data->therapistUserId) {
            throw new DomainException('Therapist account mismatch.');
        }

        $plan = SubscriptionPlan::query()->find($data->planId);

        if ($plan === null || ! $plan->is_active) {
            throw new DomainException('Selected plan is invalid or inactive.');
        }

        if (! SubscriptionPlanPricing::planSupportsPeriod($plan, $data->durationMonths)) {
            throw new DomainException('The selected duration is not available for this plan.');
        }

        $discount = $this->resolveDiscount($data->planId, $data->durationMonths, $data->discountId);

        $daysToAdd = SubscriptionDurationCalculator::daysFromMonths($data->durationMonths);
        $newEndsAt = SubscriptionDurationCalculator::extendFromCurrent(
            $profile->subscription_ends_at,
            $daysToAdd,
        );

        $subscription = DB::transaction(function () use ($profile, $plan, $discount, $data, $newEndsAt): Subscription {
            $subscription = $this->subscriptionRepository->create([
                'therapist_id' => $data->therapistUserId,
                'plan_id' => $data->planId,
                'plan_json' => $this->buildPlanSnapshot($plan),
                'discount_json' => $discount !== null ? $this->buildDiscountSnapshot($discount) : null,
                'discount_id' => $discount?->id,
                'total_price' => SubscriptionPlanPricing::computeTotal(
                    (float) $plan->price,
                    $data->durationMonths,
                    $discount,
                ),
                'start_date' => now()->toDateString(),
                'end_date' => $newEndsAt->toDateString(),
            ]);

            $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $newEndsAt,
            ]);

            return $subscription;
        });

        $this->auditLogService->log(
            'therapist.subscription_assigned',
            $profile,
            null,
            [],
            [
                'subscription_id' => (int) $subscription->id,
                'plan_id' => $data->planId,
                'duration_months' => $data->durationMonths,
                'subscription_ends_at' => $newEndsAt->toIso8601String(),
            ],
        );

        return $subscription;
    }

    public function assignManualDays(AssignManualDaysSubscriptionData $data): Subscription
    {
        $profile = $this->therapistRepository->findById($data->therapistProfileId);

        if ((int) $profile->user_id !== $data->therapistUserId) {
            throw new DomainException('Therapist account mismatch.');
        }

        $newEndsAt = SubscriptionDurationCalculator::extendFromCurrent(
            $profile->subscription_ends_at,
            $data->days,
        );

        $subscription = DB::transaction(function () use ($profile, $data, $newEndsAt): Subscription {
            $subscription = $this->subscriptionRepository->create([
                'therapist_id' => $data->therapistUserId,
                'plan_id' => null,
                'plan_json' => [
                    'type' => 'manual_extension',
                    'days_added' => $data->days,
                ],
                'discount_json' => null,
                'discount_id' => null,
                'total_price' => 0,
                'start_date' => now()->toDateString(),
                'end_date' => $newEndsAt->toDateString(),
                'notes' => $data->notes,
            ]);

            $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $newEndsAt,
            ]);

            return $subscription;
        });

        $this->auditLogService->log(
            'therapist.subscription_manual_days',
            $profile,
            null,
            [],
            [
                'subscription_id' => (int) $subscription->id,
                'days_added' => $data->days,
                'subscription_ends_at' => $newEndsAt->toIso8601String(),
            ],
        );

        return $subscription;
    }

    private function resolveDiscount(int $planId, int $durationMonths, ?int $discountId): ?DiscountSubscriptionPlan
    {
        if ($discountId === null) {
            return null;
        }

        $eligible = $this->discountRepository->findActiveForPlan($planId);

        if ($eligible === null || (int) $eligible->id !== $discountId) {
            throw new DomainException('The selected discount is invalid for this plan.');
        }

        if (! SubscriptionPlanPricing::discountAppliesToPeriod($eligible, $durationMonths)) {
            throw new DomainException('The selected discount does not apply to this billing period.');
        }

        return $eligible;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPlanSnapshot(SubscriptionPlan $plan): array
    {
        return [
            'id' => (int) $plan->id,
            'name' => $plan->name,
            'price' => (float) $plan->price,
            'max_patients' => (int) $plan->max_patients,
            'max_storage_mb' => (int) $plan->max_storage_mb,
            'has_1_month' => (bool) $plan->has_1_month,
            'has_3_month' => (bool) $plan->has_3_month,
            'has_6_month' => (bool) $plan->has_6_month,
            'has_12_month' => (bool) $plan->has_12_month,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDiscountSnapshot(DiscountSubscriptionPlan $discount): array
    {
        return [
            'id' => (int) $discount->id,
            'discount_type' => $discount->discount_type instanceof DiscountType
                ? $discount->discount_type->value
                : (string) $discount->discount_type,
            'discount_value' => (float) $discount->discount_value,
            'is_active' => (bool) $discount->is_active,
            'expiry_date' => $discount->expiry_date?->format('Y-m-d'),
            'has_1_month' => (bool) $discount->has_1_month,
            'has_3_month' => (bool) $discount->has_3_month,
            'has_6_month' => (bool) $discount->has_6_month,
            'has_12_month' => (bool) $discount->has_12_month,
        ];
    }
}
