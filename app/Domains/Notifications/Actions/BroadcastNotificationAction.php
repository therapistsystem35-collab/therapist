<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Notifications\DTO\BroadcastNotificationData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Jobs\BroadcastNotificationsJob;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Notifications\Support\NotificationInboxRealtime;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class BroadcastNotificationAction
{
    private const int AUDIT_BODY_MAX_CHARS = 200;

    /**
     * Recipients per queued job. Keeps job payloads and insert batches bounded
     * so “all patients / all therapists” blasts scale without a 120s single-job cliff.
     */
    public const int RECIPIENT_CHUNK_SIZE = 250;

    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationInboxRealtime $inboxRealtime,
    ) {}

    /**
     * @return array{recipient_count: int, recipient_ids: list<int>}
     */
    public function execute(BroadcastNotificationData $data): array
    {
        $actor = User::query()->find($data->actorUserId);

        if ($actor === null || ! Gate::forUser($actor)->allows('broadcast', Notification::class)) {
            throw new AuthorizationException('Only administrators can broadcast notifications.');
        }

        $title = trim($data->title);
        $message = trim($data->message);

        if ($title === '' || $message === '') {
            throw new InvalidArgumentException('Broadcast title and message are required.');
        }

        $specificUserIds = collect($data->specificUserIds)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($data->audience === BroadcastAudience::SpecificUser && $specificUserIds === []) {
            throw new InvalidArgumentException('At least one specific user is required for Specific User broadcasts.');
        }

        if ($data->audience === BroadcastAudience::TherapistsByPlan
            && ($data->subscriptionPlanId === null || $data->subscriptionPlanId <= 0)) {
            throw new InvalidArgumentException('A subscription plan is required for Therapists by plan broadcasts.');
        }

        $recipientIds = $this->notificationService->resolveBroadcastRecipientIds(
            $data->audience,
            $specificUserIds,
            $data->subscriptionPlanId,
        );

        if ($data->audience === BroadcastAudience::SpecificUser && $recipientIds === []) {
            throw new InvalidArgumentException('The selected users could not be found.');
        }

        $planId = $data->audience === BroadcastAudience::TherapistsByPlan
            ? $data->subscriptionPlanId
            : null;
        $planName = null;

        if ($planId !== null && $planId > 0) {
            $planName = SubscriptionPlan::query()->whereKey($planId)->value('name');
            $planName = is_string($planName) && $planName !== '' ? $planName : null;
        }

        $this->auditLogService->log(
            'admin.broadcast_notification_sent',
            null,
            $data->actorUserId,
            [],
            [
                'audience' => $data->audience->value,
                'recipient_count' => count($recipientIds),
                'title' => $title,
                'specific_user_ids' => $data->audience === BroadcastAudience::SpecificUser
                    ? $specificUserIds
                    : [],
                'plan_id' => $planId,
                'plan_name' => $planName,
                'body' => mb_substr($message, 0, self::AUDIT_BODY_MAX_CHARS),
            ],
            'admin_broadcast',
            null,
        );

        if ($recipientIds !== []) {
            foreach (array_chunk($recipientIds, self::RECIPIENT_CHUNK_SIZE) as $chunk) {
                BroadcastNotificationsJob::dispatch(
                    $data->actorUserId,
                    $title,
                    $message,
                    $chunk,
                );
            }

            // Toast immediately from the web process (Reverb env that already works
            // for mark-as-read). The queued job inserts rows then pushes count-only.
            foreach ($recipientIds as $toUserId) {
                $this->inboxRealtime->publishCreatedNotice(
                    listenerUserId: $toUserId,
                    title: $title,
                    body: $message,
                    type: SystemNotificationType::AdminBroadcast->value,
                );
            }
        }

        return [
            'recipient_count' => count($recipientIds),
            'recipient_ids' => $recipientIds,
        ];
    }
}
