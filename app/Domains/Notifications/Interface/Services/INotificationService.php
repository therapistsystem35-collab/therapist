<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Interface\Services;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\DTOs\NotificationFilterData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Collection;

interface INotificationService
{
    public function notify(NotifiableEvent $event): void;

    /**
     * Resolve recipient user ids for an admin broadcast audience.
     *
     * Bulk audiences exclude soft-deleted (Eloquent SoftDeletes), inactive, and
     * blocked users. "All Users" also excludes role=admin. TherapistsByPlan matches
     * therapists whose latest plan subscription equals $subscriptionPlanId. Specific
     * User returns surviving ids from $specificUserIds (soft-deleted excluded; no
     * active/blocked filter).
     *
     * @param  list<int>  $specificUserIds
     * @return list<int>
     */
    public function resolveBroadcastRecipientIds(
        BroadcastAudience $audience,
        array $specificUserIds = [],
        ?int $subscriptionPlanId = null,
    ): array;

    /**
     * Typeahead suggestions for Specific User broadcast targeting.
     * Excludes soft-deleted, inactive, and blocked users (search UX); includes all roles.
     * Already-picked ids in $excludeUserIds are omitted from results.
     *
     * @param  list<int>  $excludeUserIds
     * @return list<array{id: int, name: string, role: string, phone: ?string, email: ?string, label: string}>
     */
    public function searchBroadcastUsers(string $term, int $limit = 8, array $excludeUserIds = []): array;

    /**
     * Resolve a single selectable user for chip display (active, unblocked, not soft-deleted).
     *
     * @return array{id: int, name: string, role: string, phone: ?string, email: ?string, label: string}|null
     */
    public function findBroadcastSelectableUser(int $userId): ?array;

    public function getForUser(int $userId, int $limit = 20): Collection;

    /**
     * @return list<int>
     */
    public function visibleUserIdsFor(int $userId): array;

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
