<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Repositories;

use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\System_Loggings\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

final class AuditLogRepository implements IAuditLogRepository
{
    public function listRecent(int $limit): Collection
    {
        return AuditLog::query()
            ->with(['user:id,name,email,role'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 500)))
            ->get();
    }

    public function countCreatedSince(Carbon $moment): int
    {
        return AuditLog::query()->where('created_at', '>=', $moment)->count();
    }

    public function countActionLikeSince(string $pattern, Carbon $moment): int
    {
        return AuditLog::query()
            ->where('created_at', '>=', $moment)
            ->where('action', 'like', $pattern)
            ->count();
    }

    public function countWithUserSince(Carbon $moment): int
    {
        return AuditLog::query()
            ->where('created_at', '>=', $moment)
            ->whereNotNull('user_id')
            ->count();
    }

    public function countWithoutUserSince(Carbon $moment): int
    {
        return AuditLog::query()
            ->where('created_at', '>=', $moment)
            ->whereNull('user_id')
            ->count();
    }
}
