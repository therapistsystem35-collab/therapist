<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Repositories\NotificationRepository;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\GrantReferralGiftData;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\ReferralGiftSupport;
use App\Domains\Therapists\Repositories\TherapistRepository;

final class GrantReferralGiftToTherapistAction
{
    public function __construct(
        private readonly TherapistSubscriptionAssignmentService $assignManualDaysAction,
        private readonly NotificationRepository $notificationRepository,
        private readonly TherapistRepository $therapistRepository,
    ) {}

    public function execute(GrantReferralGiftData $data): Subscription
    {
        $subscription = $this->assignManualDaysAction->assignManualDays(new AssignManualDaysSubscriptionData(
            therapistProfileId: $data->therapistProfileId,
            therapistUserId: $data->therapistUserId,
            days: ReferralGiftSupport::giftDays(),
            notes: ReferralGiftSupport::buildNotes($data->notes),
        ));

        $profile = $this->therapistRepository->findById($data->therapistProfileId);

        $this->therapistRepository->update($profile, [
            'referral_gift_granted_at' => now(),
            'referral_gift_popup_acknowledged_at' => null,
        ]);

        $this->notificationRepository->create(new CreateNotificationData(
            type: SystemNotificationType::REFERRAL_GIFT_GRANTED,
            toUserId: $data->therapistUserId,
            fromUserId: $data->adminUserId,
            title: 'You got a free month!',
            message: 'TheraLink gifted you 1 free month because a friend subscribed through you.',
        ));

        return $subscription;
    }
}
