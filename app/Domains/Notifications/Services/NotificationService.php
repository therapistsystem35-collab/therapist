<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Services;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Notifications\Routing\NotificationRouter;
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

        // Phase 2 hook — dispatch to email/WhatsApp channels here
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
        $this->repository->markRead($notificationId, $userId);
    }

    public function markAllAsRead(int $userId): void
    {
        $this->repository->markAllRead($userId);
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
        if ($ids === []) {
            return;
        }

        $this->repository->deleteForUser($ids, $userId);
    }
}
