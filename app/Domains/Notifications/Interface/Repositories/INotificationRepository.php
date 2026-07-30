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

    /**
     * @param list<int> $userIds
     */
    public function getForUsers(array $userIds, int $limit): Collection;

    public function countUnread(int $userId): int;

    /**
     * @param list<int> $userIds
     */
    public function countUnreadForUsers(array $userIds): int;

    public function markRead(int $notificationId, int $userId): void;

    /**
     * @param list<int> $userIds
     */
    public function markReadForUsers(int $notificationId, array $userIds): void;

    public function markAllRead(int $userId): void;

    /**
     * @param list<int> $userIds
     */
    public function markAllReadForUsers(array $userIds): void;

    public function getForUserFiltered(
        int $userId,
        int $limit,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection;

    /**
     * @param list<int> $userIds
     */
    public function getForUsersFiltered(
        array $userIds,
        int $limit,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection;

    public function deleteForUser(array $ids, int $userId): void;

    /**
     * @param list<int> $userIds
     */
    public function deleteForUsers(array $ids, array $userIds): void;

    public function listForUser(int $userId, NotificationFilterData $filters): Collection;

    /**
     * @param list<int> $userIds
     */
    public function listForUsers(array $userIds, NotificationFilterData $filters): Collection;

    public function unreadCount(int $userId): int;

    /**
     * @param list<int> $userIds
     */
    public function unreadCountForUsers(array $userIds): int;

    public function markAsRead(int $notificationId, int $userId): void;

    /**
     * @param list<int> $userIds
     */
    public function markAsReadForUsers(int $notificationId, array $userIds): void;

    public function markAllAsRead(int $userId): void;

    /**
     * @param list<int> $userIds
     */
    public function markAllAsReadForUsers(array $userIds): void;

    public function bulkDelete(array $ids, int $userId): void;

    /**
     * @param list<int> $userIds
     */
    public function bulkDeleteForUsers(array $ids, array $userIds): void;

    public function findForUser(int $notificationId, int $userId): ?Notification;

    /**
     * @param list<int> $userIds
     */
    public function findForUsers(int $notificationId, array $userIds): ?Notification;

    /**
     * @return array{total: int, unread: int, system: int, activity: int}
     */
    public function countsByTab(int $userId, NotificationFilterData $filters): array;

    /**
     * @param list<int> $userIds
     *
     * @return array{total: int, unread: int, system: int, activity: int}
     */
    public function countsByTabForUsers(array $userIds, NotificationFilterData $filters): array;

    public function countFiltered(int $userId, NotificationFilterData $filters): int;

    /**
     * @param list<int> $userIds
     */
    public function countFilteredForUsers(array $userIds, NotificationFilterData $filters): int;

    public function markAllAsReadFiltered(int $userId, NotificationFilterData $filters): int;

    /**
     * @param list<int> $userIds
     */
    public function markAllAsReadFilteredForUsers(array $userIds, NotificationFilterData $filters): int;

    public function deleteAllFiltered(int $userId, NotificationFilterData $filters): int;

    /**
     * @param list<int> $userIds
     */
    public function deleteAllFilteredForUsers(array $userIds, NotificationFilterData $filters): int;
}
