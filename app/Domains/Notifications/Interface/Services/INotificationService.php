<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Interface\Services;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\DTOs\NotificationFilterData;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Collection;

interface INotificationService
{
    public function notify(NotifiableEvent $event): void;

    public function getForUser(int $userId, int $limit = 20): Collection;

    public function countUnread(int $userId): int;

    public function markAsRead(int $notificationId, int $userId): void;

    public function findForUser(int $notificationId, int $userId): ?Notification;

    public function markAllAsRead(int $userId): void;

    public function getFiltered(
        int $userId,
        int $limit = 20,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection;

    public function deleteSelected(array $ids, int $userId): void;

    public function listForUser(int $userId, NotificationFilterData $filters): Collection;

    public function unreadCount(int $userId): int;

    public function bulkDelete(array $ids, int $userId): void;

    /**
     * @return array{total: int, unread: int, system: int, activity: int}
     */
    public function countsByTab(int $userId, NotificationFilterData $filters): array;

    public function countFiltered(int $userId, NotificationFilterData $filters): int;

    public function markAllAsReadFiltered(int $userId, NotificationFilterData $filters): int;

    public function deleteAllFiltered(int $userId, NotificationFilterData $filters): int;
}
