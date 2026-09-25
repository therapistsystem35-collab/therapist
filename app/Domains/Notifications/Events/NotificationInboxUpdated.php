<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Realtime inbox signal for one listening user (recipient or guardian).
 *
 * @phpstan-type SlimNotification array{
 *     id: int,
 *     title: string,
 *     type: string,
 *     body: string,
 *     created_at: string|null
 * }
 */
final class NotificationInboxUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    /**
     * @param  SlimNotification|null  $notification
     */
    public function __construct(
        public readonly int $listenerUserId,
        public readonly int $unreadCount,
        public readonly ?array $notification = null,
        public readonly string $reason = 'created',
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Domains.Users.Models.User.'.$this->listenerUserId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'notification.inbox.updated';
    }

    /**
     * @return array{unread_count: int, reason: string, notification: SlimNotification|null}
     */
    public function broadcastWith(): array
    {
        return [
            'unread_count' => $this->unreadCount,
            'reason' => $this->reason,
            'notification' => $this->notification,
        ];
    }
}
