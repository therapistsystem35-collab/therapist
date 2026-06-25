<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Repositories;

use App\Domains\Notifications\DTOs\CreateNotificationData;
use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Collection;

final class NotificationRepository implements INotificationRepository
{
    public function create(CreateNotificationData $data): Notification
    {
        return Notification::create([
            'from_user_id' => $data->fromUserId,
            'to_user_id'   => $data->toUserId,
            'title'        => $data->title,
            'message'      => $data->message,
            'type'         => $data->type->value(),
            'status'       => 'unread',
        ]);
    }

    public function getForUser(int $userId, int $limit): Collection
    {
        return Notification::query()
            ->where('to_user_id', $userId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public function countUnread(int $userId): int
    {
        return Notification::query()
            ->where('to_user_id', $userId)
            ->where('status', 'unread')
            ->count();
    }

    public function markRead(int $notificationId, int $userId): void
    {
        Notification::query()
            ->where('id', $notificationId)
            ->where('to_user_id', $userId)
            ->update(['status' => 'read']);
    }

    public function markAllRead(int $userId): void
    {
        Notification::query()
            ->where('to_user_id', $userId)
            ->where('status', 'unread')
            ->update(['status' => 'read']);
    }

    public function getForUserFiltered(
        int $userId,
        int $limit,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection {
        $query = Notification::query()
            ->where('to_user_id', $userId);

        if ($fromDate !== null) {
            $query->whereDate('created_at', '>=', $fromDate);
        }

        if ($toDate !== null) {
            $query->whereDate('created_at', '<=', $toDate);
        }

        return $query
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public function deleteForUser(array $ids, int $userId): void
    {
        Notification::query()
            ->where('to_user_id', $userId)
            ->whereIn('id', $ids)
            ->delete();
    }
}
