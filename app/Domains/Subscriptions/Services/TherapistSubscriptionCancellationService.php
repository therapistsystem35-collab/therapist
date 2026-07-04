<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Interface\Repositories\IAddValidityDayRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionCancellationService;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class TherapistSubscriptionCancellationService implements ITherapistSubscriptionCancellationService
{
    public const CANCELLATION_GRACE_DAYS = 7;

    private const CANCELLATION_GRACE_NOTES = 'Cancellation grace period — 7 days to renew or subscribe';

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly ISubscriptionRepository $subscriptionRepository,
        private readonly IAddValidityDayRepository $addValidityDayRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function cancelForTherapist(CancelTherapistSubscriptionData $data): Carbon
    {
        $profile = $this->therapistRepository->findByUserId($data->therapistUserId);

        if ($profile === null) {
            throw new DomainException('Therapist profile not found.');
        }

        $latestPlanSubscription = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist($data->therapistUserId);

        if ($latestPlanSubscription !== null && $latestPlanSubscription->status === SubscriptionStatus::Cancelled) {
            throw new DomainException('This subscription has already been cancelled.');
        }

        $subscription = $this->subscriptionRepository->findLatestCancellablePlanSubscriptionForTherapist($data->therapistUserId);

        if ($subscription === null) {
            throw new DomainException('No active plan subscription to cancel.');
        }

        if ($subscription->status === SubscriptionStatus::Cancelled) {
            throw new DomainException('This subscription has already been cancelled.');
        }

        $previousEndsAt = $profile->subscription_ends_at?->copy();
        $resetEndsAt = now();
        $graceDays = self::CANCELLATION_GRACE_DAYS;
        $cancelledAt = now();
        $validityDay = null;
        $newEndsAt = $resetEndsAt->copy();

        DB::transaction(function () use (
            $profile,
            $subscription,
            $data,
            $cancelledAt,
            $resetEndsAt,
            $graceDays,
            &$validityDay,
            &$newEndsAt,
        ): void {
            $this->subscriptionRepository->markCancelled($subscription, $cancelledAt);

            $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $resetEndsAt,
            ]);

            $validityDay = $this->addValidityDayRepository->create([
                'therapist_id' => $data->therapistUserId,
                'therapist_profile_id' => (int) $profile->id,
                'days' => $graceDays,
                'from_date' => $resetEndsAt,
                'to_date' => SubscriptionDurationCalculator::extendFromCurrent($resetEndsAt, $graceDays),
                'notes' => self::CANCELLATION_GRACE_NOTES,
            ]);

            $newEndsAt = SubscriptionDurationCalculator::extendFromCurrent($resetEndsAt, $graceDays);

            $this->therapistRepository->update($profile, [
                'subscription_ends_at' => $newEndsAt,
            ]);
        });

        $this->auditLogService->log(
            'therapist.subscription_cancelled',
            $profile,
            null,
            [
                'subscription_ends_at' => $previousEndsAt?->toIso8601String(),
            ],
            [
                'subscription_id' => (int) $subscription->id,
                'reset_subscription_ends_at' => $resetEndsAt->toIso8601String(),
                'subscription_ends_at' => $newEndsAt->toIso8601String(),
                'cancelled_at' => $cancelledAt->toIso8601String(),
                'days_added' => $graceDays,
                'add_validity_day_id' => $validityDay instanceof AddValidityDay ? (int) $validityDay->id : null,
            ],
        );

        Log::info('Subscription: cancelled by therapist', [
            'therapist_user_id' => $data->therapistUserId,
            'subscription_id' => (int) $subscription->id,
            'add_validity_day_id' => $validityDay instanceof AddValidityDay ? (int) $validityDay->id : null,
            'changed_by' => auth()->id(),
        ]);

        return $newEndsAt;
    }
}
