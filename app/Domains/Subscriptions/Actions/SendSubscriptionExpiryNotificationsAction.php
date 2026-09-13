<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Subscriptions\DTO\SubscriptionExpiryNotificationRunResult;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Support\SubscriptionExpiryNotificationWindow;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final class SendSubscriptionExpiryNotificationsAction
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(): SubscriptionExpiryNotificationRunResult
    {
        $settings = AdminSetting::query()->find(1);

        if ($settings !== null && ! $settings->expiry_reminders) {
            return new SubscriptionExpiryNotificationRunResult(
                skipped: true,
                skipReason: 'Expiry reminders are disabled. Skipping.',
                notified: 0,
            );
        }

        $adminUser = User::query()->where('role', UserRole::Admin->value)->first();

        if ($adminUser === null) {
            return new SubscriptionExpiryNotificationRunResult(
                skipped: true,
                skipReason: 'No admin user found. Skipping.',
                notified: 0,
            );
        }

        $profiles = TherapistProfile::query()
            ->whereNotNull('subscription_ends_at')
            ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))
            ->with('user')
            ->get();

        $notified = 0;

        foreach ($profiles as $profile) {
            $user = $profile->user;

            if ($user === null || $profile->subscription_ends_at === null) {
                continue;
            }

            $type = SubscriptionExpiryNotificationWindow::resolveNotificationType($profile->subscription_ends_at);

            if ($type === null) {
                continue;
            }

            if ($type === SubscriptionExpiryNotificationWindow::TYPE_EXPIRED) {
                $this->markPlanExpiredIfNeeded($user);
            }

            $therapistName = trim(((string) $user->first_name).' '.((string) $user->last_name));

            if ($therapistName === '') {
                $therapistName = 'Therapist';
            }

            $expiryDate = $profile->subscription_ends_at->format('Y-m-d');
            $messages = $this->buildMessages($type, $therapistName, $expiryDate, $profile->subscription_ends_at);

            if ($this->createIfNotDuplicate(
                toUserId: (int) $user->id,
                type: $type,
                fromUserId: (int) $adminUser->id,
                title: $messages['therapist']['title'],
                message: $messages['therapist']['message'],
            )) {
                $notified++;
            }

            if ($this->createIfNotDuplicate(
                toUserId: (int) $adminUser->id,
                type: $type,
                fromUserId: (int) $adminUser->id,
                title: $messages['admin']['title'],
                message: $messages['admin']['message'],
                distinctByMessage: true,
            )) {
                $notified++;
            }
        }

        return new SubscriptionExpiryNotificationRunResult(
            skipped: false,
            skipReason: null,
            notified: $notified,
        );
    }

    private function markPlanExpiredIfNeeded(User $user): void
    {
        $planId = Subscription::query()
            ->where('therapist_id', (int) $user->id)
            ->latest('id')
            ->value('plan_id');

        $latestPlanSubscription = $this->subscriptionRepository
            ->findLatestPlanSubscriptionForTherapist((int) $user->id);

        if ($latestPlanSubscription !== null
            && $latestPlanSubscription->status !== SubscriptionStatus::Expired) {
            $this->subscriptionRepository->markExpired($latestPlanSubscription);

            $this->auditLogService->log(
                'subscription.expired_by_scheduler',
                $latestPlanSubscription,
                null,
                [],
                [
                    'therapist_user_id' => (int) $user->id,
                    'plan_id' => $planId !== null ? (int) $planId : null,
                    'subscription_id' => (int) $latestPlanSubscription->id,
                ],
            );
        }

        Log::warning('Subscription: plan expired', [
            'therapist_user_id' => (int) $user->id,
            'plan_id' => $planId !== null ? (int) $planId : null,
        ]);
    }

    /**
     * @return array{
     *     therapist: array{title: string, message: string},
     *     admin: array{title: string, message: string}
     * }
     */
    private function buildMessages(string $type, string $therapistName, string $expiryDate, Carbon $endsAt): array
    {
        if ($type === 'subscription_expiry_7d') {
            $daysUntilExpiry = SubscriptionExpiryNotificationWindow::daysUntilExpiry($endsAt);

            return [
                'therapist' => [
                    'title' => "Subscription Expiring in {$daysUntilExpiry} Days",
                    'message' => "Your subscription expires in {$daysUntilExpiry} days on {$expiryDate}.",
                ],
                'admin' => [
                    'title' => 'Therapist Should Renew Plan',
                    'message' => "{$therapistName} should renew their subscription plan — it expires in {$daysUntilExpiry} days on {$expiryDate}.",
                ],
            ];
        }

        return match ($type) {
            'subscription_expiry_1d' => [
                'therapist' => [
                    'title' => 'Subscription Expiring Tomorrow',
                    'message' => "Your subscription expires tomorrow ({$expiryDate}). Renew now to avoid losing access.",
                ],
                'admin' => [
                    'title' => 'Therapist Should Renew Plan',
                    'message' => "{$therapistName} should renew their subscription plan — it expires tomorrow ({$expiryDate}).",
                ],
            ],
            'subscription_expired' => [
                'therapist' => [
                    'title' => 'Subscription Expired',
                    'message' => "Your subscription expired on {$expiryDate}. Contact your administrator.",
                ],
                'admin' => [
                    'title' => 'Therapist Plan Expired',
                    'message' => "{$therapistName}'s subscription plan expired on {$expiryDate}. Follow up so they can renew.",
                ],
            ],
            default => throw new InvalidArgumentException("Unknown subscription notification type: {$type}"),
        };
    }

    private function createIfNotDuplicate(
        int $toUserId,
        string $type,
        int $fromUserId,
        string $title,
        string $message,
        bool $distinctByMessage = false,
    ): bool {
        $query = Notification::query()
            ->where('to_user_id', $toUserId)
            ->where('type', $type)
            ->where('created_at', '>=', today());

        if ($distinctByMessage) {
            $query->where('message', $message);
        }

        if ($query->exists()) {
            return false;
        }

        Notification::query()->create([
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'status' => 'unread',
        ]);

        return true;
    }
}
