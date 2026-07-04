<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionCancellationService;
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

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly ISubscriptionRepository $subscriptionRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function cancelForTherapist(CancelTherapistSubscriptionData $data): Carbon
    {
        $profile = $this->therapistRepository->findByUserId($data->therapistUserId);

        if ($profile === null) {
            throw new DomainException('Therapist profile not found.');
        }

        $latestPlanSubscription = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist($data->therapistUserId);

        if ($latestPlanSubscription !== null && $latestPlanSubscription->cancelled_at !== null) {
            throw new DomainException('This subscription has already been cancelled.');
        }

        $subscription = $this->subscriptionRepository->findLatestCancellablePlanSubscriptionForTherapist($data->therapistUserId);

        if ($subscription === null) {
            throw new DomainException('No active plan subscription to cancel.');
        }

        if ($subscription->cancelled_at !== null) {
            throw new DomainException('This subscription has already been cancelled.');
        }

        $previousEndsAt = $profile->subscription_ends_at?->copy();
        $newEndsAt = SubscriptionDurationCalculator::fromNow(self::CANCELLATION_GRACE_DAYS);
        $cancelledAt = now();

        DB::transaction(function () use ($profile, $subscription, $cancelledAt, $newEndsAt): void {
            $this->subscriptionRepository->markCancelled($subscription, $cancelledAt);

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
                'subscription_ends_at' => $newEndsAt->toIso8601String(),
                'cancelled_at' => $cancelledAt->toIso8601String(),
            ],
        );

        Log::info('Subscription: cancelled by therapist', [
            'therapist_user_id' => $data->therapistUserId,
            'subscription_id' => (int) $subscription->id,
            'changed_by' => auth()->id(),
        ]);

        return $newEndsAt;
    }
}
