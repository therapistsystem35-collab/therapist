<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Events\TherapistPlanChanged;
use App\Domains\Subscriptions\History\EndDateChange;
use App\Domains\Subscriptions\History\EndDateChangeReason;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\PaymentRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Subscriptions\Support\SubscriptionPlanUsageGuard;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Repositories\WhishPaymentIntentRepository;
use App\Domains\Therapists\Repositories\TherapistRepository;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

final class WhishSubscriptionFulfillmentService
{
    public const PROVIDER = 'whish';

    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly DiscountSubscriptionPlanRepository $discountRepository,
        private readonly PaymentRepository $paymentRepository,
        private readonly AuditLogService $auditLogService,
        private readonly SubscriptionPlanUsageGuard $planUsageGuard,
        private readonly WhishPaymentIntentRepository $intentRepository,
        private readonly WhishPaymentNotifier $notifier,
    ) {}

    public function fulfillSubscriptionIntent(WhishPaymentIntent $intent): WhishPaymentIntent
    {
        if ($intent->purpose !== WhishPaymentPurpose::Subscription) {
            throw new DomainException('Intent is not a subscription checkout.');
        }

        if ($intent->status === WhishPaymentIntentStatus::Success && $intent->subscription_id !== null) {
            return $intent->fresh() ?? $intent;
        }

        $context = $intent->context ?? [];
        $therapistProfileId = (int) ($context['therapist_profile_id'] ?? 0);
        $therapistUserId = (int) ($context['therapist_user_id'] ?? 0);
        $planId = (int) ($context['plan_id'] ?? 0);
        $durationMonths = (int) ($context['duration_months'] ?? 0);

        if ($therapistProfileId <= 0 || $therapistUserId <= 0 || $planId <= 0 || $durationMonths <= 0) {
            throw new DomainException('Subscription intent context is incomplete.');
        }

        $profile = $this->therapistRepository->findById($therapistProfileId);

        if ((int) $profile->user_id !== $therapistUserId) {
            throw new DomainException('Therapist account mismatch.');
        }

        $plan = SubscriptionPlan::query()->find($planId);

        if ($plan === null || ! $plan->is_active) {
            throw new DomainException('Selected plan is invalid or inactive.');
        }

        if ((float) $plan->price <= 0) {
            throw new DomainException('Selected plan is not available for self-service checkout.');
        }

        if (! SubscriptionPlanPricing::planSupportsPeriod($plan, $durationMonths)) {
            throw new DomainException('The selected duration is not available for this plan.');
        }

        $this->planUsageGuard->assertFitsCurrentUsage(
            $plan,
            $therapistUserId,
            SubscriptionPlanUsageGuard::AUDIENCE_THERAPIST,
        );

        $discount = $this->resolveDiscountForPeriod($planId, $durationMonths);
        $daysToAdd = SubscriptionDurationCalculator::daysFromMonths($durationMonths);
        $newEndsAt = $profile->subscription_ends_at;
        $totalPrice = round((float) $intent->amount, 2);
        $profileLimits = $this->planUsageGuard->profileLimitsFromPlan($plan, $therapistUserId);

        $rejected = WhishPaymentNotifier::NOT_APPLIED;
        $alreadyApplied = false;

        $subscription = DB::transaction(function () use (
            $intent,
            $profile,
            $plan,
            $discount,
            $therapistUserId,
            $planId,
            $durationMonths,
            $daysToAdd,
            &$newEndsAt,
            $totalPrice,
            $profileLimits,
            &$rejected,
            &$alreadyApplied,
        ): ?Subscription {
            $locked = WhishPaymentIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === WhishPaymentIntentStatus::Success && $locked->subscription_id !== null) {
                $alreadyApplied = true;

                return Subscription::query()->findOrFail((int) $locked->subscription_id);
            }

            // Locked so that two payments cannot both extend from the same end date.
            $endsAt = $this->therapistRepository->lockForUpdate($profile)->subscription_ends_at;
            $latestPlanId = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist($therapistUserId)?->plan_id;

            // Checked under the profile lock: a second payment for one period must not replace the plan.
            $applied = $this->intentRepository->findSubscriptionFulfilledSinceCreationOf($locked);
            if ($applied !== null) {
                $locked->forceFill([
                    'status' => WhishPaymentIntentStatus::Error,
                    'last_error' => "Not applied: {$applied->external_id} was fulfilled after this checkout was created.",
                ])->save();
                $locked->appendEvent('subscription.second_payment_rejected', [
                    'applied_external_id' => $applied->external_id,
                ]);

                return null;
            }

            // Under the same lock as the admin's assignment, so the admin's choice is never overwritten.
            if ($this->intentRepository->planAssignedByAdminSince($locked)) {
                $rejected = WhishPaymentNotifier::PLAN_CHANGED;
                $locked->forceFill([
                    'status' => WhishPaymentIntentStatus::Error,
                    'last_error' => 'Not applied: an admin assigned a plan after this checkout was created. Refund it or check it by hand.',
                ])->save();
                $locked->appendEvent('subscription.plan_changed_rejected', []);

                return null;
            }

            // Renewing the same plan keeps the time left; another plan starts now.
            $newEndsAt = (int) $latestPlanId === $planId
                ? SubscriptionDurationCalculator::renewal($endsAt, $daysToAdd)
                : SubscriptionDurationCalculator::fromNow($daysToAdd);

            $this->subscriptionRepository->cancelActiveRowsForTherapist($therapistUserId);

            $subscription = $this->subscriptionRepository->create([
                'therapist_id' => $therapistUserId,
                'plan_id' => $planId,
                'duration' => $durationMonths,
                'plan_json' => $this->buildPlanSnapshot($plan),
                'discount_json' => $discount !== null ? $this->buildDiscountSnapshot($discount) : null,
                'discount_id' => $discount?->id,
                'total_price' => $totalPrice,
                'status' => SubscriptionStatus::Active,
            ]);

            $payment = $this->paymentRepository->create([
                'subscription_id' => (int) $subscription->id,
                'amount' => $totalPrice,
                'currency' => strtoupper((string) $intent->currency),
                'payment_provider' => self::PROVIDER,
                'transaction_id' => $intent->external_id,
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'failed_at' => null,
                'invoice_number' => sprintf('INV-%s-%06d', now()->format('Y'), (int) $subscription->id),
                'notes' => 'Whish Pay — subscription checkout.',
                'provider_response' => [
                    'gateway' => self::PROVIDER,
                    'external_id' => $intent->external_id,
                    'payer_phone' => $intent->payer_phone,
                    'collect_status' => 'success',
                    'amount_verified' => (bool) (($locked->context ?? [])['amount_verified'] ?? false),
                ],
            ]);

            EndDateChangeReason::because(EndDateChangeReason::WHISH_PAYMENT, fn () => $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $newEndsAt,
                'max_patients' => $profileLimits['max_patients'],
                'max_storage' => $profileLimits['max_storage'],
            ]), (int) $payment->id, (int) $locked->id);

            // A payment always leaves its row, even when the end date comes out unchanged.
            EndDateChange::query()->firstOrCreate(['whish_payment_intent_id' => (int) $locked->id], [
                'therapist_user_id' => $therapistUserId,
                'old_ends_at' => $endsAt,
                'new_ends_at' => $newEndsAt,
                'reason' => EndDateChangeReason::WHISH_PAYMENT,
                'payment_id' => (int) $payment->id,
            ]);

            $locked->forceFill([
                'status' => WhishPaymentIntentStatus::Success,
                'subscription_id' => (int) $subscription->id,
                'payment_id' => (int) $payment->id,
                'last_error' => null,
                // Closes the admin task, when there was one.
                'context' => isset($locked->context['needs_review'])
                    ? [...$locked->context, 'resolved_at' => now()->toIso8601String()]
                    : $locked->context,
            ])->save();

            $locked->appendEvent('subscription.fulfilled', [
                'subscription_id' => (int) $subscription->id,
                'payment_id' => (int) $payment->id,
                'subscription_ends_at' => $newEndsAt->toIso8601String(),
            ]);

            Event::dispatch(new TherapistPlanChanged($therapistUserId));

            return $subscription;
        });

        if ($subscription === null) {
            $this->notifier->tellOnce($intent, $rejected);

            return $intent->fresh() ?? $intent;
        }

        // A second caller that found the work done records nothing.
        if ($alreadyApplied) {
            return $intent->fresh() ?? $intent;
        }

        $this->auditLogService->log(
            AuditAction::TherapistSubscriptionSubscribedWhish,
            $profile,
            null,
            [],
            [
                'subscription_id' => (int) $subscription->id,
                'plan_id' => $planId,
                'duration_months' => $durationMonths,
                'total_price' => $totalPrice,
                'external_id' => $intent->external_id,
                'subscription_ends_at' => $newEndsAt?->toIso8601String(),
            ],
        );

        $this->notifier->confirm($intent);

        return $intent->fresh() ?? $intent;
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
            'has_12_month' => (bool) $discount->has_12_month,
        ];
    }
}
