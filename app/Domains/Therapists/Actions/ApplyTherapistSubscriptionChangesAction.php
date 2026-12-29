<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Exceptions\FreeTrialAlreadyUsedException;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\DTO\ApplyTherapistSubscriptionChangesResult;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistService;
use App\Domains\Therapists\Support\TherapistSubscriptionSnapshots;

/**
 * Allowed Therapists↔Subscriptions orchestrator for Admin therapist plan/duration updates.
 * Keeps payment charge + subscription row mutations out of {@see TherapistService}.
 */
final class ApplyTherapistSubscriptionChangesAction
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly ISubscriptionPaymentGateway $paymentGateway,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Runs before anything is saved: a therapist gets one free trial ever, so
     * switching them onto a trial plan they are not already on is refused when
     * they have had one.
     *
     * @throws FreeTrialAlreadyUsedException
     */
    public function assertAllowed(TherapistProfile $profile, UpdateTherapistDTO $dto): void
    {
        if ($dto->planId === null) {
            return;
        }

        $plan = SubscriptionPlan::query()->find($dto->planId);
        if ($plan === null || ! (bool) $plan->is_free_trial) {
            return;
        }

        $therapistUserId = (int) $profile->user_id;
        $latest = $this->subscriptionRepository->findLatestForTherapist($therapistUserId);
        if ($latest !== null && (int) $latest->plan_id === (int) $plan->id) {
            return;
        }

        if ($this->subscriptionRepository->hasUsedFreeTrial($therapistUserId)) {
            throw new FreeTrialAlreadyUsedException;
        }
    }

    /**
     * Writes the subscription row and returns the profile overrides. Dispatches nothing: the caller
     * saves the overrides and then announces the entitlement change, so a reconcile never reads
     * the new plan next to the old end date.
     */
    public function execute(TherapistProfile $profile, UpdateTherapistDTO $dto): ApplyTherapistSubscriptionChangesResult
    {
        if ($dto->planId === null && $dto->durationMonths === null) {
            return ApplyTherapistSubscriptionChangesResult::none();
        }

        $profileExtraUpdates = [];
        $planChanged = false;
        $wasLockedOut = TherapistSubscriptionGuard::isLockedOut($profile->user);

        $latestSubscription = $profile->user
            ->subscriptions()
            ->latest('id')
            ->first();

        $previousPlanId = $latestSubscription !== null ? (int) $latestSubscription->plan_id : null;

        if ($latestSubscription !== null) {
            $subscriptionUpdates = [];

            if ($dto->planId !== null) {
                $subscriptionUpdates['plan_id'] = $dto->planId;

                $newPlan = SubscriptionPlan::query()->find($dto->planId);
                if ($newPlan !== null) {
                    $subscriptionUpdates['plan_json'] = TherapistSubscriptionSnapshots::plan($newPlan);
                    $subscriptionUpdates['total_price'] = (float) $newPlan->price;
                }
            }

            if ($subscriptionUpdates !== []) {
                $latestSubscription->update($subscriptionUpdates);
            }

            if ($dto->planId !== null) {
                $this->logPlanChange($profile, $previousPlanId, $dto->planId);
                $planChanged = $previousPlanId !== $dto->planId;
            }
        } elseif ($dto->planId !== null) {
            $months = $dto->durationMonths ?? 1;
            $plan = SubscriptionPlan::query()->find($dto->planId);

            $this->subscriptionRepository->cancelActiveRowsForTherapist((int) $profile->user->id);

            $totalPrice = $plan !== null ? (float) $plan->price : 0.0;

            $subscription = Subscription::create([
                'therapist_id' => $profile->user->id,
                'plan_id' => $dto->planId,
                'plan_json' => $plan !== null ? TherapistSubscriptionSnapshots::plan($plan) : null,
                'discount_json' => null,
                'discount_id' => null,
                'total_price' => $totalPrice,
                'status' => SubscriptionStatus::Active,
            ]);

            // An admin grant is free: the row records the plan, no money.
            $this->paymentGateway->charge($subscription, 0.0);

            $this->logPlanChange($profile, null, $dto->planId);
            $planChanged = true;

            if ($dto->durationMonths === null) {
                $profileExtraUpdates['subscription_ends_at'] = SubscriptionDurationCalculator::extendFromCurrent(
                    $profile->subscription_ends_at,
                    SubscriptionDurationCalculator::daysFromMonths($months),
                );
            }
        }

        if ($dto->durationMonths !== null) {
            $profileExtraUpdates['subscription_ends_at'] = SubscriptionDurationCalculator::extendFromCurrent(
                $profile->subscription_ends_at,
                SubscriptionDurationCalculator::daysFromMonths($dto->durationMonths),
            );
        }

        $newEndsAt = $profileExtraUpdates['subscription_ends_at'] ?? null;
        $liftsLockout = $wasLockedOut && $newEndsAt !== null && $newEndsAt->isFuture();

        return new ApplyTherapistSubscriptionChangesResult($profileExtraUpdates, $planChanged || $liftsLockout);
    }

    private function logPlanChange(TherapistProfile $profile, ?int $oldPlanId, int $newPlanId): void
    {
        if ($oldPlanId !== null && $oldPlanId === $newPlanId) {
            return;
        }

        $oldValues = [];
        if ($oldPlanId !== null) {
            $oldPlan = SubscriptionPlan::query()->find($oldPlanId);
            $oldValues = [
                'plan_id' => $oldPlanId,
                'plan_name' => $oldPlan?->name,
            ];
        }

        $newPlan = SubscriptionPlan::query()->find($newPlanId);

        $this->auditLogService->log(
            AuditAction::TherapistPlanChanged,
            $profile,
            null,
            $oldValues,
            [
                'plan_id' => $newPlanId,
                'plan_name' => $newPlan?->name,
            ],
        );
    }
}
