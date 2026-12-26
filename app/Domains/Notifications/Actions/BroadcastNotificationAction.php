<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Notifications\DTO\BroadcastNotificationData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Jobs\BroadcastNotificationsJob;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class BroadcastNotificationAction
{
    private const int AUDIT_BODY_MAX_CHARS = 200;

    /**
     * Recipients per queued job. Sized for insert + sync Reverb fan-out
     * within the job timeout under typical Reverb latency.
     */
    public const int RECIPIENT_CHUNK_SIZE = 100;

    /** Hard cap so one admin action cannot enqueue unbounded worker load. */
    public const int MAX_RECIPIENTS_PER_BROADCAST = 5_000;

    /** Stagger consecutive chunk jobs to avoid a Reverb stampede. */
    private const int CHUNK_DISPATCH_STAGGER_SECONDS = 2;

    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly AuditLogService $auditLogService,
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

        if (count($recipientIds) > self::MAX_RECIPIENTS_PER_BROADCAST) {
            self::rejectOversizedAudience(count($recipientIds));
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
            AuditAction::AdminBroadcastNotificationSent,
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
            foreach (array_values(array_chunk($recipientIds, self::RECIPIENT_CHUNK_SIZE)) as $index => $chunk) {
                BroadcastNotificationsJob::dispatch(
                    $data->actorUserId,
                    $title,
                    $message,
                    $chunk,
                )->delay(now()->addSeconds($index * self::CHUNK_DISPATCH_STAGGER_SECONDS));
            }
        }

        return [
            'recipient_count' => count($recipientIds),
            'recipient_ids' => $recipientIds,
        ];
    }

    public static function rejectOversizedAudience(int $recipientCount): void
    {
        if ($recipientCount > self::MAX_RECIPIENTS_PER_BROADCAST) {
            throw new InvalidArgumentException(sprintf(
                'Broadcast audience exceeds the maximum of %d recipients. Narrow the audience and try again.',
                self::MAX_RECIPIENTS_PER_BROADCAST,
            ));
        }
    }
}
