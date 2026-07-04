<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistSelfSubscriptionService;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class TherapistSelfSubscriptionService implements ITherapistSelfSubscriptionService
{
    private const BYTES_PER_MB = 1024 * 1024;

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly ISubscriptionRepository $subscriptionRepository,
        private readonly IDiscountSubscriptionPlanRepository $discountRepository,
        private readonly ISubscriptionPaymentGateway $paymentGateway,
        private readonly IAuditLogService $auditLogService,
        private readonly IPatientRepository $patientRepository,
        private readonly IFileUsageRepository $fileUsageRepository,
    ) {}

    public function subscribeViaDemoPayment(SubscribeTherapistPlanData $data): Subscription
    {
        $profile = $this->therapistRepository->findById($data->therapistProfileId);

        if ((int) $profile->user_id !== $data->therapistUserId) {
            throw new DomainException('Therapist account mismatch.');
        }

        $plan = SubscriptionPlan::query()->find($data->planId);

        if ($plan === null || ! $plan->is_active) {
            throw new DomainException('Selected plan is invalid or inactive.');
        }

        if ((float) $plan->price <= 0) {
            throw new DomainException('Selected plan is not available for self-service checkout.');
        }

        if (! SubscriptionPlanPricing::planSupportsPeriod($plan, $data->durationMonths)) {
            throw new DomainException('The selected duration is not available for this plan.');
        }

        $this->assertPlanCoversCurrentUsage($plan, $data->therapistUserId);

        $discount = $this->resolveDiscountForPeriod($data->planId, $data->durationMonths);

        $daysToAdd = SubscriptionDurationCalculator::daysFromMonths($data->durationMonths);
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
            'therapist.subscription_subscribed_demo',
            $profile,
            null,
            [],
            [
                'subscription_id' => (int) $subscription->id,
                'plan_id' => $data->planId,
                'duration_months' => $data->durationMonths,
                'total_price' => $totalPrice,
                'subscription_ends_at' => $newEndsAt->toIso8601String(),
            ],
        );

        Log::info('Subscription: therapist self-subscribed via demo payment', [
            'therapist_user_id' => $data->therapistUserId,
            'plan_id' => $data->planId,
            'subscription_id' => (int) $subscription->id,
        ]);

        return $subscription;
    }

    private function assertPlanCoversCurrentUsage(SubscriptionPlan $plan, int $therapistUserId): void
    {
        $currentPatients = $this->patientRepository->countForTherapist($therapistUserId);
        $planMaxPatients = (int) $plan->max_patients;

        if ($planMaxPatients < $currentPatients) {
            throw new DomainException(sprintf(
                'This plan allows up to %d patients, but you already have %d. Choose a plan with a higher patient limit.',
                $planMaxPatients,
                $currentPatients,
            ));
        }

        $usedBytes = $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
        $planBytes = (int) $plan->max_storage_mb * self::BYTES_PER_MB;

        if ($planBytes < $usedBytes) {
            throw new DomainException(sprintf(
                'This plan allows %d MB of storage, but you already use %d MB. Choose a plan with more storage.',
                (int) $plan->max_storage_mb,
                (int) ceil($usedBytes / self::BYTES_PER_MB),
            ));
        }
    }

    private function resolveDiscountForPeriod(int $planId, int $durationMonths): ?DiscountSubscriptionPlan
    {
        $discount = $this->discountRepository->findActiveForPlan($planId);

        if ($discount === null) {
            return null;
        }

        if (! SubscriptionPlanPricing::isDiscountCurrentlyValid($discount)) {
            return null;
        }

        if (! SubscriptionPlanPricing::discountAppliesToPeriod($discount, $durationMonths)) {
            return null;
        }

        return $discount;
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
