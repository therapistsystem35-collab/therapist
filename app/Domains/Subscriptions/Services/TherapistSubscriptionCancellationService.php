<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Therapists\Repositories\TherapistRepository;
use DomainException;
use Illuminate\Support\Carbon;

final class TherapistSubscriptionCancellationService
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Marks the plan subscription cancelled. Access runs to the end date already paid for, which
     * is returned unchanged.
     */
    public function cancelForTherapist(CancelTherapistSubscriptionData $data): ?Carbon
    {
        $profile = $this->therapistRepository->findByUserId($data->therapistUserId);

        if ($profile === null) {
            throw new DomainException('Therapist profile not found.');
        }

        $latestPlanSubscription = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist($data->therapistUserId);

        if ($latestPlanSubscription !== null && $latestPlanSubscription->status === SubscriptionStatus::Cancelled) {
            throw new DomainException(__('subscription.already_cancelled'));
        }

        $subscription = $this->subscriptionRepository->findLatestCancellablePlanSubscriptionForTherapist($data->therapistUserId);

        if ($subscription === null) {
            throw new DomainException(__('subscription.nothing_to_cancel'));
        }

        $cancelledAt = now();
        $endsAt = $profile->subscription_ends_at?->copy();

        $this->subscriptionRepository->markCancelled($subscription, $cancelledAt);

        $this->auditLogService->log(
            AuditAction::TherapistSubscriptionCancelled,
            $profile,
            null,
            [],
            [
                'subscription_id' => (int) $subscription->id,
                'subscription_ends_at' => $endsAt?->toIso8601String(),
                'cancelled_at' => $cancelledAt->toIso8601String(),
            ],
        );

        return $endsAt;
    }
}
