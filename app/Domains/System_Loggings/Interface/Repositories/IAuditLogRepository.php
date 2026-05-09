<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Interface\Repositories;

use App\Domains\System_Loggings\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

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
}
