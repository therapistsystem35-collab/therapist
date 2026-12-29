<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Repositories;

use App\Core\Support\Like;
use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class NotificationRepository
{
    private const int PRUNE_BATCH = 2000;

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

    /**
     * Bulk-insert identical admin broadcast rows for a recipient chunk.
     *
     * @param  list<int>  $recipientUserIds
     * @return int Number of rows inserted
     */
    public function bulkCreateAdminBroadcast(
        int $fromUserId,
        string $title,
        string $message,
        array $recipientUserIds,
    ): int {
        $recipientUserIds = collect($recipientUserIds)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($recipientUserIds === []) {
            return 0;
        }

        $now = now();
        $type = SystemNotificationType::AdminBroadcast->value;
        $metadata = json_encode(['source' => 'admin_broadcast'], JSON_THROW_ON_ERROR);

        $rows = array_map(
            static fn (int $toUserId): array => [
                'from_user_id' => $fromUserId,
                'to_user_id' => $toUserId,
                'user_id' => $toUserId,
                'title' => $title,
                'message' => $message,
                'body' => $message,
                'type' => $type,
                'status' => 'unread',
                'read_at' => null,
                'severity' => null,
                'metadata' => $metadata,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $recipientUserIds,
        );

        Notification::query()->insert($rows);

        return count($rows);
    }

    public function hasPatientLimitNotification(int $userId, int $maxPatients): bool
    {
        return Notification::query()
            ->where('to_user_id', $userId)
            ->where('type', SystemNotificationType::PATIENT_LIMIT_REACHED->value)
            ->whereJsonContains('metadata', ['max_patients' => $maxPatients])
            ->exists();
    }

    public function listForUsers(array $userIds, NotificationFilterData $filters): Collection
    {
        $query = $this->baseQueryForUsers($userIds);

        $this->applyTabFilter($query, $filters->tab);
        $this->applyDateRangeFilter($query, $filters);
        $this->applySearchFilter($query, $filters);

        // Cap deep OFFSET so inbox pages stay index-friendly with
        // (to_user_id|user_id, created_at). Full keyset can follow when the
        // The inbox drops numbered totals.
        $maxOffset = 2000;
        $offset = min(max(0, $filters->offset), $maxOffset);

        return $query
            ->with('fromUser')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip($offset)
            ->take(max(1, $filters->limit))
            ->get();
    }

    public function unreadCountForUsers(array $userIds): int
    {
        return $this->baseQueryForUsers($userIds)
            ->unread()
            ->count();
    }

    /**
     * Unread counts keyed by recipient user id (uses to_user_id; matches create() writes).
     *
     * @param  list<int>  $userIds
     * @return array<int, int>
     */
    public function unreadCountsByToUserId(array $userIds): array
    {
        $userIds = collect($userIds)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return [];
        }

        /** @var array<int, int> */
        return Notification::query()
            ->unread()
            ->whereIn('to_user_id', $userIds)
            ->selectRaw('to_user_id, COUNT(*) as aggregate')
            ->groupBy('to_user_id')
            ->pluck('aggregate', 'to_user_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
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

    public function markAllAsReadForUsers(array $userIds): void
    {
        $this->baseQueryForUsers($userIds)
            ->unread()
            ->update([
                'read_at' => now(),
                'status' => 'read',
            ]);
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
            'total' => (int) ($row?->total ?? 0),
            'unread' => (int) ($row?->unread_count ?? 0),
            'system' => (int) ($row?->system_count ?? 0),
            'activity' => (int) ($row?->activity_count ?? 0),
        ];
    }

    /**
     * Total count matching the current tab + date filter (used for Load More label).
     */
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
    public function deleteAllFilteredForUsers(array $userIds, NotificationFilterData $filters): int
    {
        $query = $this->baseQueryForUsers($userIds);

        $this->applyTabFilter($query, $filters->tab);
        $this->applyDateRangeFilter($query, $filters);
        $this->applySearchFilter($query, $filters);

        return $query->delete();
    }

    /**
     * @param  list<int>  $userIds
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

        $like = Like::contains($term);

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
            'booking_link_paused' => 'warning',
            'booking_confirmation_failed', 'booking_request_expiring' => 'warning',
            'whatsapp_recipients_95', 'whatsapp_quality_dropped', 'whatsapp_account_update' => 'danger',
            'whatsapp_recipients_80', 'whatsapp_limit_changed' => 'warning',
            default => null,
        };
    }

    /** Deletes read notifications created before `$before`. Read means what the unread count treats as read. */
    public function deleteReadCreatedBefore(Carbon $before): int
    {
        return $this->deleteInBatches(fn () => Notification::query()
            ->where('created_at', '<', $before)
            ->whereNotNull('read_at')
            ->where('status', '!=', 'unread'));
    }

    /** Deletes every notification created before `$before`, read or not. */
    public function deleteCreatedBefore(Carbon $before): int
    {
        return $this->deleteInBatches(fn () => Notification::query()->where('created_at', '<', $before));
    }

    /**
     * Deletes "export ready" notifications whose download link expired before `$expiredBefore`. Their button
     * no longer works (ExportReadyDownloadGate), so the row is only clutter. A missing or unreadable expiry
     * keeps the row; the age rules still remove it later.
     */
    public function deleteExportReadyExpiredBefore(Carbon $expiredBefore): int
    {
        $ids = [];

        Notification::query()
            ->where('type', SystemNotificationType::EXPORT_READY->value)
            ->select(['id', 'metadata'])
            ->chunkById(self::PRUNE_BATCH, function (Collection $rows) use ($expiredBefore, &$ids): void {
                foreach ($rows as $row) {
                    $expiresAt = $row->metadata['action_expires_at'] ?? null;

                    if (! is_string($expiresAt) || $expiresAt === '') {
                        continue;
                    }

                    try {
                        if (Carbon::parse($expiresAt)->lt($expiredBefore)) {
                            $ids[] = (int) $row->id;
                        }
                    } catch (\Throwable) {
                        // Unreadable date: leave it to the age rules.
                    }
                }
            });

        $deleted = 0;

        foreach (array_chunk($ids, self::PRUNE_BATCH) as $chunk) {
            $deleted += Notification::query()->whereIn('id', $chunk)->delete();
        }

        return $deleted;
    }

    /**
     * Deletes in small id batches, so no single statement holds a long lock on the table people read
     * their inbox from.
     *
     * @param  \Closure(): Builder<Notification>  $query
     */
    private function deleteInBatches(\Closure $query): int
    {
        $deleted = 0;

        do {
            $ids = $query()->orderBy('id')->limit(self::PRUNE_BATCH)->pluck('id');
            $batch = $ids->isEmpty() ? 0 : Notification::query()->whereIn('id', $ids)->delete();
            $deleted += $batch;
        } while ($ids->count() === self::PRUNE_BATCH);

        return $deleted;
    }
}
