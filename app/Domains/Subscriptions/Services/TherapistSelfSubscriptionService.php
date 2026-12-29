<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Support\PaymentMutationDedupGuard;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\DTO\TherapistSubscribeResult;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Events\TherapistPlanChanged;
use App\Domains\Subscriptions\History\EndDateChangeReason;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Subscriptions\Support\SubscriptionPlanUsageGuard;
use App\Domains\Subscriptions\Whish\DTO\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Subscriptions\Whish\WhishPayClient;
use App\Domains\Therapists\Repositories\TherapistRepository;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

final class TherapistSelfSubscriptionService
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly DiscountSubscriptionPlanRepository $discountRepository,
        private readonly ISubscriptionPaymentGateway $paymentGateway,
        private readonly AuditLogService $auditLogService,
        private readonly SubscriptionPlanUsageGuard $planUsageGuard,
        private readonly PaymentMutationDedupGuard $paymentMutationDedupGuard,
        private readonly WhishPayClient $whishPayClient,
        private readonly WhishCheckoutService $whishCheckoutService,
    ) {}

    /** How a self-service checkout is paid: `demo` grants for free and never happens in production. */
    public function checkoutMode(): string
    {
        if ($this->whishPayClient->isConfigured()) {
            return 'whish';
        }

        return app()->isProduction() ? 'contact' : 'demo';
    }

    public function subscribe(SubscribeTherapistPlanData $data): TherapistSubscribeResult
    {
        $profile = $this->therapistRepository->findById($data->therapistProfileId);

        if ((int) $profile->user_id !== $data->therapistUserId) {
            throw new DomainException('Therapist account mismatch.');
        }

        $plan = SubscriptionPlan::query()->find($data->planId);
        $this->assertPlanAvailableForSelfServiceCheckout($plan);

        if (! SubscriptionPlanPricing::planSupportsPeriod($plan, $data->durationMonths)) {
            throw new DomainException('The selected duration is not available for this plan.');
        }

        $this->planUsageGuard->assertFitsCurrentUsage(
            $plan,
            $data->therapistUserId,
            SubscriptionPlanUsageGuard::AUDIENCE_THERAPIST,
        );

        $discount = $this->resolveDiscountForPeriod($data->planId, $data->durationMonths);

        $totalPrice = SubscriptionPlanPricing::computeTotal(
            (float) $plan->price,
            $data->durationMonths,
            $discount,
        );

        if ($this->checkoutMode() === 'whish') {
            return $this->checkoutViaWhish($data, $plan, $discount, $totalPrice);
        }

        $this->assertDemoCheckoutAllowed();

        $this->paymentMutationDedupGuard->guard(
            mutationType: 'subscription-self-pay',
            actorId: $data->therapistUserId,
            targetKey: $data->planId.'|'.$data->durationMonths,
            amount: $totalPrice,
        );

        return $this->subscribeViaDemoPayment($data, $plan, $discount, $totalPrice);
    }

    /** One open link per therapist: the lock covers the check of open links and the creation of the new one. */
    private function checkoutViaWhish(
        SubscribeTherapistPlanData $data,
        SubscriptionPlan $plan,
        ?DiscountSubscriptionPlan $discount,
        float $totalPrice,
    ): TherapistSubscribeResult {
        $lock = Cache::lock('whish-subscription-checkout:'.$data->therapistUserId, 120);

        if (! $lock->get()) {
            throw new DomainException(__('subscription.checkout_busy'));
        }

        try {
            $reusable = $this->whishCheckoutService->reusableCollectUrl(
                $data->therapistUserId,
                $data->planId,
                $data->durationMonths,
                $totalPrice,
            );

            if ($reusable !== null) {
                return new TherapistSubscribeResult(
                    redirectToWhish: true,
                    collectUrl: $reusable,
                    externalId: null,
                    subscription: null,
                );
            }

            $checkout = $this->whishCheckoutService->startCheckout(new StartWhishCheckoutData(
                purpose: WhishPaymentPurpose::Subscription->value,
                amount: $totalPrice,
                currency: (string) config('services.whish.currency', 'USD'),
                invoice: sprintf(
                    'TheraLink %s — %d month(s)',
                    (string) $plan->name,
                    $data->durationMonths,
                ),
                initiatedByUserId: $data->therapistUserId,
                context: [
                    'therapist_profile_id' => $data->therapistProfileId,
                    'therapist_user_id' => $data->therapistUserId,
                    'plan_id' => $data->planId,
                    'duration_months' => $data->durationMonths,
                    'discount_id' => $discount?->id,
                    'expected_amount' => $totalPrice,
                ],
            ));

            return new TherapistSubscribeResult(
                redirectToWhish: true,
                collectUrl: $checkout->collectUrl,
                externalId: $checkout->intent->external_id,
                subscription: null,
            );
        } finally {
            $lock->release();
        }
    }

    private function assertDemoCheckoutAllowed(): void
    {
        if (app()->isProduction()) {
            throw new DomainException(__('subscription.checkout_contact_us'));
        }
    }

    public function subscribeViaDemoPayment(
        SubscribeTherapistPlanData $data,
        ?SubscriptionPlan $plan = null,
        ?DiscountSubscriptionPlan $discount = null,
        ?float $totalPrice = null,
    ): TherapistSubscribeResult {
        $this->assertDemoCheckoutAllowed();

        $plan ??= SubscriptionPlan::query()->find($data->planId);
        $this->assertPlanAvailableForSelfServiceCheckout($plan);

        $totalPrice ??= SubscriptionPlanPricing::computeTotal(
            (float) $plan->price,
            $data->durationMonths,
            $discount,
        );

        $profile = $this->therapistRepository->findById($data->therapistProfileId);
        $daysToAdd = SubscriptionDurationCalculator::daysFromMonths($data->durationMonths);
        $profileLimits = $this->planUsageGuard->profileLimitsFromPlan($plan, $data->therapistUserId);

        $newEndsAt = null;

        $subscription = DB::transaction(function () use ($profile, $plan, $discount, $data, $daysToAdd, &$newEndsAt, $totalPrice, $profileLimits): Subscription {
            // Locked so that two purchases cannot both extend from the same end date.
            $endsAt = $this->therapistRepository->lockForUpdate($profile)->subscription_ends_at;
            $latestPlanId = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist($data->therapistUserId)?->plan_id;

            // Renewing the same plan keeps the time left; another plan starts now.
            $newEndsAt = (int) $latestPlanId === $data->planId
                ? SubscriptionDurationCalculator::renewal($endsAt, $daysToAdd)
                : SubscriptionDurationCalculator::fromNow($daysToAdd);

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

            EndDateChangeReason::because(EndDateChangeReason::DEMO_PAYMENT, fn () => $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $newEndsAt,
                'max_patients' => $profileLimits['max_patients'],
                'max_storage' => $profileLimits['max_storage'],
            ]));

            Event::dispatch(new TherapistPlanChanged($data->therapistUserId));

            return $subscription;
        });

        $this->auditLogService->log(
            AuditAction::TherapistSubscriptionSubscribedDemo,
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

        return new TherapistSubscribeResult(
            redirectToWhish: false,
            collectUrl: null,
            externalId: null,
            subscription: $subscription,
        );
    }

    private function assertPlanAvailableForSelfServiceCheckout(?SubscriptionPlan $plan): void
    {
        if ($plan === null || ! $plan->is_active) {
            throw new DomainException('Selected plan is invalid or inactive.');
        }

        if ((float) $plan->price <= 0 || (bool) $plan->is_free_trial) {
            throw new DomainException('Selected plan is not available for self-service checkout.');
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
