<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Realtime signal that the therapist's appointments calendar feed should refetch.
 * Broadcast on the same private user channel as the inbox.
 */
final class TherapistCalendarUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public readonly int $therapistId,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Domains.Users.Models.User.'.$this->therapistId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'calendar.updated';
    }

    /**
     * @return array{therapist_id: int}
     */
    public function broadcastWith(): array
    {
        return [
            'therapist_id' => $this->therapistId,
        ];
    }
}
