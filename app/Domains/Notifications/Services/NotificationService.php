<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Services;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\DTOs\NotificationFilterData;
use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Routing\NotificationRouter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

final class NotificationService implements INotificationService
{
    public function __construct(
        private readonly INotificationRepository $repository,
        private readonly NotificationRouter $router,
    ) {}

    public function notify(NotifiableEvent $event): void
    {
        foreach ($this->router->resolve($event) as $notificationData) {
            $this->repository->create($notificationData);
        }
    }

    public function getForUser(int $userId, int $limit = 20): Collection
    {
        return $this->repository->getForUser($userId, $limit);
    }

    public function countUnread(int $userId): int
    {
        return $this->repository->countUnread($userId);
    }

    public function markAsRead(int $notificationId, int $userId): void
    {
        if ($this->findForUser($notificationId, $userId) === null) {
            throw new AuthorizationException('You are not allowed to mark this notification as read.');
        }

        $this->repository->markAsRead($notificationId, $userId);
    }

    public function findForUser(int $notificationId, int $userId): ?Notification
    {
        return $this->repository->findForUser($notificationId, $userId);
    }

    public function markAllAsRead(int $userId): void
    {
        $this->repository->markAllAsRead($userId);
    }

    public function getFiltered(
        int $userId,
        int $limit = 20,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection {
        return $this->repository->getForUserFiltered($userId, $limit, $fromDate, $toDate);
    }

    public function deleteSelected(array $ids, int $userId): void
    {
        $this->bulkDelete($ids, $userId);
    }

    public function listForUser(int $userId, NotificationFilterData $filters): Collection
    {
        return $this->repository->listForUser($userId, $filters);
    }

    public function unreadCount(int $userId): int
    {
        return $this->repository->unreadCount($userId);
    }

    public function bulkDelete(array $ids, int $userId): void
    {
        if ($ids === []) {
            return;
        }

        foreach ($ids as $id) {
            if ($this->repository->findForUser((int) $id, $userId) === null) {
                throw new AuthorizationException('You are not allowed to delete one or more selected notifications.');
            }
        }

        $this->repository->bulkDelete($ids, $userId);
    }

    public function countsByTab(int $userId, NotificationFilterData $filters): array
    {
        return $this->repository->countsByTab($userId, $filters);
    }

    public function countFiltered(int $userId, NotificationFilterData $filters): int
    {
        return $this->repository->countFiltered($userId, $filters);
    }

    public function markAllAsReadFiltered(int $userId, NotificationFilterData $filters): int
    {
        return $this->repository->markAllAsReadFiltered($userId, $filters);
    }

    public function deleteAllFiltered(int $userId, NotificationFilterData $filters): int
    {
        return $this->repository->deleteAllFiltered($userId, $filters);
    }
}
