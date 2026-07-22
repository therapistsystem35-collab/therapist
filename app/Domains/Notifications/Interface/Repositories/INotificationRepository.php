<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Interface\Repositories;

use App\Domains\Notifications\DTOs\CreateNotificationData;
use App\Domains\Notifications\DTOs\NotificationFilterData;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Collection;

interface INotificationRepository
{
    public function create(CreateNotificationData $data): Notification;

    public function hasPatientLimitNotification(int $userId, int $maxPatients): bool;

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

    public function listForUser(int $userId, NotificationFilterData $filters): Collection;

    public function unreadCount(int $userId): int;

    public function markAsRead(int $notificationId, int $userId): void;

    public function markAllAsRead(int $userId): void;

    public function bulkDelete(array $ids, int $userId): void;

    public function findForUser(int $notificationId, int $userId): ?Notification;

    /**
     * @return array{total: int, unread: int, system: int, activity: int}
     */
    public function countsByTab(int $userId, NotificationFilterData $filters): array;

    public function countFiltered(int $userId, NotificationFilterData $filters): int;

    public function markAllAsReadFiltered(int $userId, NotificationFilterData $filters): int;

    public function deleteAllFiltered(int $userId, NotificationFilterData $filters): int;
}
