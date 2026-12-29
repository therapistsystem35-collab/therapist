<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Events\TherapistPlanChanged;
use App\Domains\Subscriptions\Exceptions\FreeTrialAlreadyUsedException;
use App\Domains\Subscriptions\History\EndDateChangeReason;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\AddValidityDayRepository;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Subscriptions\Support\SubscriptionPlanUsageGuard;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Users\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class TherapistSubscriptionAssignmentService
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly DiscountSubscriptionPlanRepository $discountRepository,
        private readonly AddValidityDayRepository $addValidityDayRepository,
        private readonly AuditLogService $auditLogService,
        private readonly ISubscriptionPaymentGateway $paymentGateway,
        private readonly SubscriptionPlanUsageGuard $planUsageGuard,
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

        if ((bool) $plan->is_free_trial && $this->subscriptionRepository->hasUsedFreeTrial($data->therapistUserId)) {
            throw new FreeTrialAlreadyUsedException;
        }

        $usingDays = $data->durationDays !== null && $data->durationDays > 0;
        $usingMonths = $data->durationMonths !== null && $data->durationMonths > 0;
        $usingCustom = $data->customDurationMonths !== null;

        $selectedModes = (int) $usingDays + (int) $usingMonths + (int) $usingCustom;

        if ($selectedModes !== 1) {
            throw new DomainException('Select either a billing period in months, the plan duration in days, or custom terms.');
        }

        $customDuration = null;
        $customPercent = null;

        if ($usingCustom) {
            if (! SubscriptionPlanPricing::supportsCustomTerms($plan)) {
                throw new DomainException('Custom terms are not available for this plan.');
            }

            if ($data->discountId !== null) {
                throw new DomainException('Catalog discounts cannot be combined with custom terms.');
            }

            $customDuration = (int) $data->customDurationMonths;

            if (! SubscriptionPlanPricing::isValidCustomMonths($customDuration)) {
                throw new DomainException('Custom duration must be between 1 and 12 months.');
            }

            $customPercent = round((float) ($data->customDiscountPercent ?? 0), 2);

            if (! SubscriptionPlanPricing::isValidCustomPercent($customPercent)) {
                throw new DomainException('Custom discount must be between 0 and 100 percent.');
            }

            $daysToAdd = SubscriptionDurationCalculator::daysFromMonths($customDuration);
            $discount = null;
            $totalPrice = SubscriptionPlanPricing::computeTotalFromPercent(
                (float) $plan->price,
                $customDuration,
                $customPercent,
            );
            $storedDuration = $customDuration;
        } elseif ($usingDays) {
            if ((int) ($plan->duration_days ?? 0) !== $data->durationDays) {
                throw new DomainException('The selected duration is not available for this plan.');
            }

            if ($data->discountId !== null) {
                throw new DomainException('Discounts apply to month billing periods only.');
            }

            $daysToAdd = $data->durationDays;
            $discount = null;
            $totalPrice = round(max((float) $plan->price, 0.0), 2);
            $storedDuration = null;
        } else {
            if (! SubscriptionPlanPricing::planSupportsPeriod($plan, $data->durationMonths)) {
                throw new DomainException('The selected duration is not available for this plan.');
            }

            $discount = $this->resolveDiscount($data->planId, $data->durationMonths, $data->discountId);
            $daysToAdd = SubscriptionDurationCalculator::daysFromMonths($data->durationMonths);
            $totalPrice = SubscriptionPlanPricing::computeTotal(
                (float) $plan->price,
                $data->durationMonths,
                $discount,
            );
            $storedDuration = $data->durationMonths;
        }

        $this->planUsageGuard->assertFitsCurrentUsage(
            $plan,
            $data->therapistUserId,
            SubscriptionPlanUsageGuard::AUDIENCE_ADMIN,
        );

        // Assigning a plan starts today. The admin may keep the days left, which adds to the end date instead.
        $newEndsAt = null;

        $profileLimits = $this->planUsageGuard->profileLimitsFromPlan($plan, $data->therapistUserId);

        $planSnapshot = $this->buildPlanSnapshot($plan);

        if ($customDuration !== null) {
            $planSnapshot['billing_mode'] = 'custom_admin';
        }

        $discountSnapshot = match (true) {
            $discount !== null => $this->buildDiscountSnapshot($discount),
            $customPercent !== null && $customPercent > 0 => SubscriptionPlanPricing::customDiscountSnapshot($customPercent),
            default => null,
        };

        $subscription = DB::transaction(function () use ($profile, $data, $daysToAdd, &$newEndsAt, $totalPrice, $profileLimits, $storedDuration, $planSnapshot, $discountSnapshot, $discount): Subscription {
            $endsAt = $this->therapistRepository->lockForUpdate($profile)->subscription_ends_at;
            $newEndsAt = $data->keepRemainingDays
                ? SubscriptionDurationCalculator::extendFromCurrent($endsAt, $daysToAdd)
                : SubscriptionDurationCalculator::fromNow($daysToAdd);
            $this->subscriptionRepository->cancelActiveRowsForTherapist($data->therapistUserId);

            $subscription = $this->subscriptionRepository->create([
                'therapist_id' => $data->therapistUserId,
                'plan_id' => $data->planId,
                'duration' => $storedDuration,
                'plan_json' => $planSnapshot,
                'discount_json' => $discountSnapshot,
                'discount_id' => $discount?->id,
                'total_price' => $totalPrice,
                'status' => SubscriptionStatus::Active,
            ]);

            // An admin grant is free: the row records the plan, no money.
            $this->paymentGateway->charge($subscription, 0.0);

            EndDateChangeReason::because(EndDateChangeReason::ADMIN_PLAN, fn () => $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $newEndsAt,
                'max_patients' => $profileLimits['max_patients'],
                'max_storage' => $profileLimits['max_storage'],
            ]));

            Event::dispatch(new TherapistPlanChanged($data->therapistUserId));

            return $subscription;
        });

        $this->auditLogService->log(
            AuditAction::TherapistSubscriptionAssigned,
            $profile,
            null,
            [],
            [
                'subscription_id' => (int) $subscription->id,
                'plan_id' => $data->planId,
                'duration_months' => $data->durationMonths,
                'duration_days' => $data->durationDays,
                'custom_duration_months' => $customDuration,
                'custom_discount_percent' => $customPercent,
                'is_free_trial' => (bool) $plan->is_free_trial,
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

        $fromDate = $newEndsAt = null;

        $subscription = DB::transaction(function () use ($profile, $data, &$fromDate, &$newEndsAt): Subscription {
            $this->therapistRepository->lockForUpdate($profile);

            // Manual extensions add the requested days on top of the current end date
            // (resetting to "now" first when the existing window has already lapsed).
            $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);
            $newEndsAt = $fromDate->copy()->addDays($data->days);

            // Days that lift a hard lockout give back what the plan grants (reminders among them).
            $liftsLockout = $profile->user instanceof User
                && TherapistSubscriptionGuard::isLockedOut($profile->user->setRelation('therapistProfile', $profile))
                && $newEndsAt->isFuture();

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
                'is_grace' => $data->isGrace,
            ]);

            $this->addValidityDayRepository->create([
                'therapist_id' => $data->therapistUserId,
                'therapist_profile_id' => (int) $profile->id,
                'subscription_id' => $data->subscriptionId,
                'days' => $data->days,
                'from_date' => $fromDate,
                'to_date' => $newEndsAt,
                'notes' => $data->notes,
                'source' => $data->source,
            ]);

            EndDateChangeReason::because(EndDateChangeReason::ADMIN_DAYS, fn () => $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $newEndsAt,
            ]));

            if ($liftsLockout) {
                Event::dispatch(new TherapistPlanChanged($data->therapistUserId));
            }

            return $subscription;
        });

        $this->auditLogService->log(
            AuditAction::TherapistSubscriptionManualDays,
            $profile,
            null,
            [],
            [
                'subscription_id' => (int) $subscription->id,
                'days_added' => $data->days,
                'source' => $data->source->value,
                'validity_subscription_id' => $data->subscriptionId,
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
            'has_12_month' => (bool) $plan->has_12_month,
            'duration_days' => $plan->duration_days !== null ? (int) $plan->duration_days : null,
            'is_free_trial' => (bool) $plan->is_free_trial,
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
            'has_12_month' => (bool) $discount->has_12_month,
        ];
    }
}
