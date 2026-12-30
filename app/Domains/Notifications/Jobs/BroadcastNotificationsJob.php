<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Jobs;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Notifications\Actions\BroadcastNotificationAction;
use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Repositories\NotificationRepository;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Notifications\Support\NotificationInboxRealtime;
use App\Domains\Notifications\Support\NotificationUnreadCountCache;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Delivers one chunk of an admin broadcast via bulk insert.
 *
 * {@see BroadcastNotificationAction}
 * splits large audiences into multiple jobs so no single payload / timeout
 * window holds the entire recipient list.
 */
final class BroadcastNotificationsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    /**
     * @param  list<int>  $recipientUserIds
     */
    public function __construct(
        public readonly int $fromUserId,
        public readonly string $title,
        public readonly string $message,
        public readonly array $recipientUserIds,
    ) {
        // Its $timeout is above the 'redis' connection's 90 s retry_after (config/queue.php 'long').
        $this->onConnection('long');
    }

    public function handle(
        NotificationRepository $notificationRepository,
        NotificationService $notificationService,
        NotificationInboxRealtime $inboxRealtime,
    ): void {
        $recipientUserIds = collect($this->recipientUserIds)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($recipientUserIds === []) {
            return;
        }

        try {
            $notificationRepository->bulkCreateAdminBroadcast(
                $this->fromUserId,
                $this->title,
                $this->message,
                $recipientUserIds,
            );
            NotificationUnreadCountCache::forgetMany($recipientUserIds);

            $inboxRealtime->publishCreatedForRecipients(
                $recipientUserIds,
                $this->title,
                SystemNotificationType::AdminBroadcast->value,
            );

            return;
        } catch (Throwable $exception) {
            Log::warning('Notifications: admin broadcast bulk insert failed; falling back to per-recipient creates', [
                'from_user_id' => $this->fromUserId,
                'recipient_count' => count($recipientUserIds),
                'exception_class' => $exception::class,
            ]);

            try {
                SystemErrorReporter::report('notification.broadcast_bulk_insert_failed', 'warning', [
                    'from_user_id' => $this->fromUserId,
                    'recipient_count' => count($recipientUserIds),
                    'exception_class' => $exception::class,
                ], $exception);
            } catch (Throwable) {
                // Logging must never replace delivery.
            }
        }

        foreach ($recipientUserIds as $toUserId) {
            try {
                $notificationService->create(new CreateNotificationData(
                    type: SystemNotificationType::AdminBroadcast,
                    toUserId: $toUserId,
                    fromUserId: $this->fromUserId,
                    title: $this->title,
                    message: $this->message,
                    metadata: [
                        'source' => 'admin_broadcast',
                    ],
                ));
            } catch (Throwable $exception) {
                // Continue the loop: one bad recipient must not abort delivery to
                // the remaining audience. Ids only — never title/body on error channels.
                Log::warning('Notifications: admin broadcast recipient failed', [
                    'from_user_id' => $this->fromUserId,
                    'to_user_id' => $toUserId,
                    'exception_class' => $exception::class,
                ]);

                try {
                    SystemErrorReporter::report('notification.broadcast_recipient_failed', 'warning', [
                        'from_user_id' => $this->fromUserId,
                        'to_user_id' => $toUserId,
                        'exception_class' => $exception::class,
                    ], $exception);
                } catch (Throwable) {
                    // Logging must never replace the original delivery loop.
                }
            }
        }
    }
}
