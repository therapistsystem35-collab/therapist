<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Jobs;

use App\Domains\Notifications\DTOs\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;
use App\Core\ExceptionHandling\SystemErrorReporter;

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
    ) {}

    public function handle(INotificationRepository $notificationRepository): void
    {
        foreach ($this->recipientUserIds as $recipientUserId) {
            $toUserId = (int) $recipientUserId;

            if ($toUserId <= 0) {
                continue;
            }

            try {
                $notificationRepository->create(new CreateNotificationData(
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
