<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Services;

use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

final class AuditLogService implements IAuditLogService
{
    public function log(
        string $action,
        ?Model $target = null,
        ?int $actorId = null,
        array $oldValues = [],
        array $newValues = [],
        ?string $entityType = null,
        ?int $entityId = null,
    ): AuditLog {
        $resolvedActorId = $this->resolveActorId($actorId);

        return AuditLog::query()->create([
            'user_id' => $resolvedActorId,
            'action' => $action,
            'entity_type' => $target !== null ? $target->getMorphClass() : $entityType,
            'entity_id' => $target !== null ? (int) $target->getKey() : $entityId,
            'old_values' => $oldValues !== [] ? $oldValues : null,
            'new_values' => $newValues !== [] ? $newValues : null,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]);
    }

    private function resolveActorId(?int $actorId): ?int
    {
        $candidate = $actorId ?? Auth::id();

        if ($candidate === null) {
            return null;
        }

        $resolved = (int) $candidate;

        return User::query()->whereKey($resolved)->exists() ? $resolved : null;
    }
}
