<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Interface\Repositories\IAddValidityDayRepository;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TherapistSubscriptionAssignmentService implements ITherapistSubscriptionAssignmentService
{
    private const BYTES_PER_MB = 1024 * 1024;

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly ISubscriptionRepository $subscriptionRepository,
        private readonly IDiscountSubscriptionPlanRepository $discountRepository,
        private readonly IAddValidityDayRepository $addValidityDayRepository,
        private readonly IAuditLogService $auditLogService,
        private readonly IPatientRepository $patientRepository,
        private readonly IFileUsageRepository $fileUsageRepository,
        private readonly ISubscriptionPaymentGateway $paymentGateway,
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

        $this->assertPlanCoversCurrentUsage($plan, $data->therapistUserId);

        $discount = $this->resolveDiscount($data->planId, $data->durationMonths, $data->discountId);

        $daysToAdd = SubscriptionDurationCalculator::daysFromMonths($data->durationMonths);
        // Assigning a plan resets the window: the new end date is measured from now
        // plus the selected duration, ignoring any remaining time on the old subscription.
        $newEndsAt = SubscriptionDurationCalculator::fromNow($daysToAdd);
        $totalPrice = SubscriptionPlanPricing::computeTotal(
            (float) $plan->price,
            $data->durationMonths,
            $discount,
        );

        $subscription = DB::transaction(function () use ($profile, $plan, $discount, $data, $newEndsAt, $totalPrice): Subscription {
            $this->subscriptionRepository->cancelActiveRowsForTherapist($data->therapistUserId);

            $subscription = $this->subscriptionRepository->create([
                'therapist_id' => $data->therapistUserId,
                'plan_id' => $data->planId,
                'duration' => $data->durationMonths,
                'plan_json' => $this->buildPlanSnapshot($plan),
                'discount_json' => $discount !== null ? $this->buildDiscountSnapshot($discount) : null,
                'discount_id' => $discount?->id,
                'total_price' => $totalPrice,
                'status' => SubscriptionStatus::Active,
            ]);

            $this->paymentGateway->charge($subscription, $totalPrice);

            $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $newEndsAt,
                'max_patients' => (int) $plan->max_patients,
                'max_storage' => (int) $plan->max_storage_mb,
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

        Log::info('Subscription: plan assigned or changed', [
            'therapist_user_id' => $data->therapistUserId,
            'plan_id' => $data->planId,
            'changed_by' => auth()->id(),
            'changed_by_email' => auth()->user()?->email,
        ]);

        return $subscription;
    }

    public function assignManualDays(AssignManualDaysSubscriptionData $data): Subscription
    {
        $profile = $this->therapistRepository->findById($data->therapistProfileId);

        if ((int) $profile->user_id !== $data->therapistUserId) {
            throw new DomainException('Therapist account mismatch.');
        }

        // Manual extensions add the requested days on top of the current end date
        // (resetting to "now" first when the existing window has already lapsed).
        $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);
        $newEndsAt = $fromDate->copy()->addDays($data->days);

        $subscription = DB::transaction(function () use ($profile, $data, $fromDate, $newEndsAt): Subscription {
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
                'notes' => $data->notes,
                'status' => SubscriptionStatus::Active,
            ]);

            $this->addValidityDayRepository->create([
                'therapist_id' => $data->therapistUserId,
                'therapist_profile_id' => (int) $profile->id,
                'days' => $data->days,
                'from_date' => $fromDate,
                'to_date' => $newEndsAt,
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

        Log::info('Subscription: plan assigned or changed', [
            'therapist_user_id' => $data->therapistUserId,
            'plan_id' => null,
            'changed_by' => auth()->id(),
            'changed_by_email' => auth()->user()?->email,
        ]);

        return $subscription;
    }

    /**
     * Guards plan assignment against the therapist's current footprint:
     * a plan can only be assigned if its patient and storage allowances
     * are at least the therapist's existing usage. Otherwise assigning it
     * would leave the therapist instantly over the new limit.
     */
    private function assertPlanCoversCurrentUsage(
        SubscriptionPlan $plan,
        int $therapistUserId,
    ): void {
        $currentPatients = $this->patientRepository->countForTherapist($therapistUserId);
        $planMaxPatients = (int) $plan->max_patients;

        if ($planMaxPatients < $currentPatients) {
            throw new DomainException(sprintf(
                'This plan allows up to %d patients, but the therapist already has %d. Choose a plan with a higher patient limit.',
                $planMaxPatients,
                $currentPatients,
            ));
        }

        $usedBytes = $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
        $planBytes = (int) $plan->max_storage_mb * self::BYTES_PER_MB;

        if ($planBytes < $usedBytes) {
            throw new DomainException(sprintf(
                'This plan allows %d MB of storage, but the therapist already uses %d MB. Choose a plan with more storage.',
                (int) $plan->max_storage_mb,
                (int) ceil($usedBytes / self::BYTES_PER_MB),
            ));
        }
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
