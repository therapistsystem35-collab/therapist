<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Repositories;

use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Interface\Repositories\INotificationRepository;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class NotificationRepository implements INotificationRepository
{
    public function create(CreateNotificationData $data): Notification
    {
        $type = $data->type->value();

        return Notification::create([
            'from_user_id' => $data->fromUserId,
            'to_user_id' => $data->toUserId,
            'user_id' => $data->toUserId,
            'title' => $data->title,
            'message' => $data->message,
            'body' => $data->message,
            'type' => $type,
            'status' => 'unread',
            'read_at' => null,
            'severity' => $this->severityForType($type),
            'metadata' => $data->metadata,
        ]);
    }

    public function hasPatientLimitNotification(int $userId, int $maxPatients): bool
    {
        return Notification::query()
            ->where('to_user_id', $userId)
            ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
            ->whereJsonContains('metadata', ['max_patients' => $maxPatients])
            ->exists();
    }

    public function getForUser(int $userId, int $limit): Collection
    {
        return $this->getForUsers([$userId], $limit);
    }

    public function getForUsers(array $userIds, int $limit): Collection
    {
        return $this->baseQueryForUsers($userIds)
            ->with('fromUser')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public function countUnread(int $userId): int
    {
        return $this->countUnreadForUsers([$userId]);
    }

    public function countUnreadForUsers(array $userIds): int
    {
        return $this->unreadCountForUsers($userIds);
    }

    public function markRead(int $notificationId, int $userId): void
    {
        $this->markReadForUsers($notificationId, [$userId]);
    }

    public function markReadForUsers(int $notificationId, array $userIds): void
    {
        $this->markAsReadForUsers($notificationId, $userIds);
    }

    public function markAllRead(int $userId): void
    {
        $this->markAllReadForUsers([$userId]);
    }

    public function markAllReadForUsers(array $userIds): void
    {
        $this->markAllAsReadForUsers($userIds);
    }

    public function getForUserFiltered(
        int $userId,
        int $limit,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection {
        return $this->getForUsersFiltered([$userId], $limit, $fromDate, $toDate);
    }

    public function getForUsersFiltered(
        array $userIds,
        int $limit,
        ?string $fromDate = null,
        ?string $toDate = null,
    ): Collection {
        $query = $this->baseQueryForUsers($userIds);

        if ($fromDate !== null) {
            $query->whereDate('created_at', '>=', $fromDate);
        }

        if ($toDate !== null) {
            $query->whereDate('created_at', '<=', $toDate);
        }

        return $query
            ->with('fromUser')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public function deleteForUser(array $ids, int $userId): void
    {
        $this->deleteForUsers($ids, [$userId]);
    }

    public function deleteForUsers(array $ids, array $userIds): void
    {
        $this->bulkDeleteForUsers($ids, $userIds);
    }

    public function listForUser(int $userId, NotificationFilterData $filters): Collection
    {
        return $this->listForUsers([$userId], $filters);
    }

    public function listForUsers(array $userIds, NotificationFilterData $filters): Collection
    {
        $query = $this->baseQueryForUsers($userIds);

        $this->applyTabFilter($query, $filters->tab);
        $this->applyDateRangeFilter($query, $filters);
        $this->applySearchFilter($query, $filters);

        return $query
            ->with('fromUser')
            ->orderByDesc('created_at')
            ->skip(max(0, $filters->offset))
            ->take(max(1, $filters->limit))
            ->get();
    }

    public function unreadCount(int $userId): int
    {
        return $this->unreadCountForUsers([$userId]);
    }

    public function unreadCountForUsers(array $userIds): int
    {
        return $this->baseQueryForUsers($userIds)
            ->unread()
            ->count();
    }

    public function markAsRead(int $notificationId, int $userId): void
    {
        $this->markAsReadForUsers($notificationId, [$userId]);
    }

    public function markAsReadForUsers(int $notificationId, array $userIds): void
    {
        $this->baseQueryForUsers($userIds)
            ->where('id', $notificationId)
            ->update([
                'read_at' => now(),
                'status' => 'read',
            ]);
    }

    public function markAllAsRead(int $userId): void
    {
        $this->markAllAsReadForUsers([$userId]);
    }

    public function markAllAsReadForUsers(array $userIds): void
    {
        $this->baseQueryForUsers($userIds)
            ->unread()
            ->update([
                'read_at' => now(),
                'status' => 'read',
            ]);
    }

    public function bulkDelete(array $ids, int $userId): void
    {
        $this->bulkDeleteForUsers($ids, [$userId]);
    }

    public function bulkDeleteForUsers(array $ids, array $userIds): void
    {
        if ($ids === []) {
            return;
        }

        $this->baseQueryForUsers($userIds)
            ->whereIn('id', $ids)
            ->delete();
    }

    public function findForUser(int $notificationId, int $userId): ?Notification
    {
        return $this->findForUsers($notificationId, [$userId]);
    }

    public function findForUsers(int $notificationId, array $userIds): ?Notification
    {
        return $this->baseQueryForUsers($userIds)
            ->with('fromUser')
            ->where('id', $notificationId)
            ->first();
    }

    /**
     * Returns counts for all tabs scoped to the current date filter.
     *
     * @return array{total: int, unread: int, system: int, activity: int}
     */
    public function countsByTab(int $userId, NotificationFilterData $filters): array
    {
        return $this->countsByTabForUsers([$userId], $filters);
    }

    public function countsByTabForUsers(array $userIds, NotificationFilterData $filters): array
    {
        $systemTypes = $this->systemTypeValues();
        $placeholders = implode(',', array_fill(0, count($systemTypes), '?'));

        $base = $this->baseQueryForUsers($userIds);
        $this->applyDateRangeFilter($base, $filters);
        $this->applySearchFilter($base, $filters);

        $row = $base->selectRaw(
            "COUNT(*) as total,
             SUM(CASE WHEN (read_at IS NULL OR status = 'unread') THEN 1 ELSE 0 END) as unread_count,
             SUM(CASE WHEN type IN ({$placeholders}) THEN 1 ELSE 0 END) as system_count,
             SUM(CASE WHEN type NOT IN ({$placeholders}) THEN 1 ELSE 0 END) as activity_count",
            array_merge($systemTypes, $systemTypes),
        )->first();

        return [
            'total'    => (int) ($row?->total ?? 0),
            'unread'   => (int) ($row?->unread_count ?? 0),
            'system'   => (int) ($row?->system_count ?? 0),
            'activity' => (int) ($row?->activity_count ?? 0),
        ];
    }

    /**
     * Total count matching the current tab + date filter (used for Load More label).
     */
    public function countFiltered(int $userId, NotificationFilterData $filters): int
    {
        return $this->countFilteredForUsers([$userId], $filters);
    }

    public function countFilteredForUsers(array $userIds, NotificationFilterData $filters): int
    {
        $query = $this->baseQueryForUsers($userIds);

        $this->applyTabFilter($query, $filters->tab);
        $this->applyDateRangeFilter($query, $filters);
        $this->applySearchFilter($query, $filters);

        return $query->count();
    }

    /**
     * Mark ALL unread notifications as read matching current tab + date filter.
     */
    public function markAllAsReadFiltered(int $userId, NotificationFilterData $filters): int
    {
        return $this->markAllAsReadFilteredForUsers([$userId], $filters);
    }

    public function markAllAsReadFilteredForUsers(array $userIds, NotificationFilterData $filters): int
    {
        $query = $this->baseQueryForUsers($userIds)->unread();

        $this->applyTabFilter($query, $filters->tab);
        $this->applyDateRangeFilter($query, $filters);
        $this->applySearchFilter($query, $filters);

        return $query->update([
            'read_at' => now(),
            'status' => 'read',
        ]);
    }

    /**
     * Delete ALL notifications matching current tab + date filter.
     */
    public function deleteAllFiltered(int $userId, NotificationFilterData $filters): int
    {
        return $this->deleteAllFilteredForUsers([$userId], $filters);
    }

    public function deleteAllFilteredForUsers(array $userIds, NotificationFilterData $filters): int
    {
        $query = $this->baseQueryForUsers($userIds);

        $this->applyTabFilter($query, $filters->tab);
        $this->applyDateRangeFilter($query, $filters);
        $this->applySearchFilter($query, $filters);

        return $query->delete();
    }

    /**
     * @param list<int> $userIds
     */
    private function baseQueryForUsers(array $userIds)
    {
        $userIds = collect($userIds)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        return Notification::query()->where(function ($query) use ($userIds): void {
            $query->whereIn('user_id', $userIds)
                ->orWhereIn('to_user_id', $userIds);
        });
    }

    private function applyTabFilter($query, string $tab): void
    {
        match ($tab) {
            'unread' => $query->unread(),
            'system' => $query->whereIn('type', $this->systemTypeValues()),
            'activity' => $query->whereNotIn('type', $this->systemTypeValues()),
            default => null,
        };
    }

    private function applyDateRangeFilter($query, NotificationFilterData $filters): void
    {
        [$from, $to] = match ($filters->dateRange) {
            'today' => [today()->startOfDay(), today()->endOfDay()],
            'this_week' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            'this_month' => [now()->startOfMonth(), now()],
            'custom' => [
                $filters->customFrom ? Carbon::parse($filters->customFrom)->startOfDay() : null,
                $filters->customTo ? Carbon::parse($filters->customTo)->endOfDay() : null,
            ],
            default => [null, null],
        };

        $query->inDateRange($from, $to);
    }

    private function applySearchFilter($query, NotificationFilterData $filters): void
    {
        $term = trim($filters->search ?? '');

        if (strlen($term) < 2) {
            return;
        }

        $like = '%'.$term.'%';

        $query->where(function ($searchQuery) use ($like): void {
            $searchQuery
                ->where('title', 'ilike', $like)
                ->orWhere('message', 'ilike', $like)
                ->orWhere('body', 'ilike', $like);
        });
    }

    /**
     * @return list<string>
     */
    private function systemTypeValues(): array
    {
        return [
            ...array_map(
                static fn (SystemNotificationType $case): string => $case->value,
                SystemNotificationType::cases(),
            ),
            'security',
        ];
    }

    private function severityForType(string $type): ?string
    {
        return match ($type) {
            'security', 'storage_full', 'subscription_expired', 'account_suspended' => 'danger',
            'storage_95', 'patient_limit_reached', 'subscription_expiry_1d', 'subscription_expiry_7d', 'subscription_renewal_grace', 'therapist_creation_post_commit_failed' => 'warning',
            'storage_80' => 'info',
            'account_reactivated' => 'success',
            'export_ready' => 'success',
            'export_failed' => 'danger',
            'backup_failed' => 'danger',
            default => null,
        };
    }
}
