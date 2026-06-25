<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Interface\Services;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use Illuminate\Support\Collection;

interface INotificationService
{
    public function notify(NotifiableEvent $event): void;

    public function getForUser(int $userId, int $limit = 20): Collection;

    public function countUnread(int $userId): int;

    public function markAsRead(int $notificationId, int $userId): void;

    public function markAllAsRead(int $userId): void;

    public function getFiltered(
        int $userId,
        int $limit = 20,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection;

    public function deleteSelected(array $ids, int $userId): void;
}
