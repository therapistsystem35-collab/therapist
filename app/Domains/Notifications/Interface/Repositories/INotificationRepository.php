<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Interface\Repositories;

use App\Domains\Notifications\DTOs\CreateNotificationData;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Collection;

interface INotificationRepository
{
    public function create(CreateNotificationData $data): Notification;

    public function getForUser(int $userId, int $limit): Collection;

    public function countUnread(int $userId): int;

    public function markRead(int $notificationId, int $userId): void;

    public function markAllRead(int $userId): void;

    public function getForUserFiltered(
        int $userId,
        int $limit,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection;

    public function deleteForUser(array $ids, int $userId): void;
}
