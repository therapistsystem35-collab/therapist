<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Interface\Repositories;

use App\Domains\System_Loggings\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface IAuditLogRepository
{
    /**
     * Latest audit rows for admin review (newest first).
     *
     * @return Collection<int, AuditLog>
     */
    public function listRecent(int $limit): Collection;

    public function countCreatedSince(Carbon $moment): int;

    /**
     * Rows whose `action` matches a LIKE pattern (e.g. `subscription_plan.%`).
     */
    public function countActionLikeSince(string $pattern, Carbon $moment): int;

    public function countWithUserSince(Carbon $moment): int;

    public function countWithoutUserSince(Carbon $moment): int;

    public function find(int $id): ?AuditLog;

    /**
     * Distinct `action` values, sorted ascending (for filter dropdowns).
     *
     * @return list<string>
     */
    public function listDistinctActions(): array;

    /**
     * @return array<string, int>
     */
    public function countByAction(): array;

    /**
     * @return array<string, int>
     */
    public function countByEntityType(): array;

    /**
     * Paginated audit rows for the admin logs UI (newest first).
     * Total rows are capped at `$maxPages * $perPage` so navigation never exceeds `$maxPages` pages.
     */
    public function paginateForAdminTable(
        int $page,
        int $perPage,
        int $maxPages,
        ?string $search,
        ?string $roleFilter,
        ?string $actionKey,
        string $datePreset,
        ?string $dateFrom,
        ?string $dateTo,
    ): LengthAwarePaginator;

    public function deleteById(int $id): bool;

    /**
     * @param  list<int>  $ids
     * @return int Number of rows actually deleted.
     */
    public function deleteManyByIds(array $ids): int;

    /**
     * Patient-facing WhatsApp send counts for a therapist (users.id), inclusive date range.
     *
     * @return array{activation: int, reminders: int}
     */
    public function whatsAppUsageCounts(int $therapistUserId, Carbon $from, Carbon $to): array;

    /**
     * Platform-wide automated WhatsApp sends since a rolling cutoff (no therapist join).
     *
     * @return array{activation: int, reminders: int, total: int}
     */
    public function countAutomatedWhatsAppMessagesSince(Carbon $since): array;
}
