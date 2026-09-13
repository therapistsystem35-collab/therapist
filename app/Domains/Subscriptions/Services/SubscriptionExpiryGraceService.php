<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Repositories\NotificationRepository;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

final class SubscriptionExpiryGraceService
{
    public const GRACE_DAYS = 3;

    public const GRACE_NOTES = 'Auto grace: subscription expiry approaching (scheduled job)';

    public function __construct(
        private readonly TherapistSubscriptionAssignmentService $assignManualDaysAction,
        private readonly NotificationRepository $notificationRepository,
    ) {}

    /**
     * @return array{processed: int, skipped: int}
     */
    public function process(int $adminUserId): array
    {
        $profiles = TherapistProfile::query()
            ->whereNotNull('subscription_ends_at')
            ->where(function ($query): void {
                $query->whereDate('subscription_ends_at', today())
                    ->orWhereDate('subscription_ends_at', today()->addDay());
            })
            ->whereHas('user', fn ($q) => $q->whereNull('blocked_at'))
            ->with('user')
            ->get();

        $processed = 0;
        $skipped = 0;

        foreach ($profiles as $profile) {
            $user = $profile->user;

            if ($user === null || $profile->subscription_ends_at === null) {
                $skipped++;

                continue;
            }

            if ($this->alreadyGranted($profile)) {
                $skipped++;

                continue;
            }

            if ($this->notificationAlreadySentToday((int) $user->id)) {
                $skipped++;

                continue;
            }

            $expiryDate = $profile->subscription_ends_at->copy();
            $therapistName = $this->resolveTherapistName($user);

            $this->assignManualDaysAction->assignManualDays(new AssignManualDaysSubscriptionData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $profile->user_id,
                days: self::GRACE_DAYS,
                notes: self::GRACE_NOTES,
            ));

            $messages = $this->buildMessages($expiryDate, $therapistName);

            $this->notificationRepository->create(new CreateNotificationData(
                type: SystemNotificationType::SUB_RENEWAL_GRACE,
                toUserId: (int) $user->id,
                fromUserId: $adminUserId,
                title: $messages['therapist']['title'],
                message: $messages['therapist']['message'],
            ));

            if (! $this->adminNotificationAlreadySentToday($adminUserId, $messages['admin']['message'])) {
                $this->notificationRepository->create(new CreateNotificationData(
                    type: SystemNotificationType::SUB_RENEWAL_GRACE,
                    toUserId: $adminUserId,
                    fromUserId: $adminUserId,
                    title: $messages['admin']['title'],
                    message: $messages['admin']['message'],
                ));
            }

            $processed++;
        }

        return ['processed' => $processed, 'skipped' => $skipped];
    }

    private function alreadyGranted(TherapistProfile $profile): bool
    {
        $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);

        return AddValidityDay::query()
            ->where('therapist_id', (int) $profile->user_id)
            ->where('notes', self::GRACE_NOTES)
            ->whereDate('from_date', $fromDate)
            ->exists();
    }

    private function notificationAlreadySentToday(int $therapistUserId): bool
    {
        return Notification::query()
            ->where('to_user_id', $therapistUserId)
            ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
            ->where('created_at', '>=', today())
            ->exists();
    }

    private function adminNotificationAlreadySentToday(int $adminUserId, string $message): bool
    {
        return Notification::query()
            ->where('to_user_id', $adminUserId)
            ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
            ->where('message', $message)
            ->where('created_at', '>=', today())
            ->exists();
    }

    private function resolveTherapistName(User $user): string
    {
        $name = trim(((string) $user->first_name).' '.((string) $user->last_name));

        return $name !== '' ? $name : 'Therapist';
    }

    /**
     * @return array{
     *     therapist: array{title: string, message: string},
     *     admin: array{title: string, message: string}
     * }
     */
    private function buildMessages(Carbon $endsAt, string $therapistName): array
    {
        $expiryDate = $endsAt->format('Y-m-d');

        if ($endsAt->isToday()) {
            return [
                'therapist' => [
                    'title' => 'Subscription Expiring Today',
                    'message' => "Your subscription expires today ({$expiryDate}). We added 3 grace days — please renew to keep access.",
                ],
                'admin' => [
                    'title' => 'Therapist Should Renew Plan',
                    'message' => "{$therapistName} should renew their subscription plan — it expires today ({$expiryDate}). 3 grace days were added automatically.",
                ],
            ];
        }

        return [
            'therapist' => [
                'title' => 'Subscription Expiring Tomorrow',
                'message' => "Your subscription expires tomorrow ({$expiryDate}). We added 3 grace days — please renew to keep access.",
            ],
            'admin' => [
                'title' => 'Therapist Should Renew Plan',
                'message' => "{$therapistName} should renew their subscription plan — it expires tomorrow ({$expiryDate}). 3 grace days were added automatically.",
            ],
        ];
    }
}
