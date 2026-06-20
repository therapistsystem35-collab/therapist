<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Services;

use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\System_Loggings\Models\AuditLog;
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
        $resolvedActorId = $actorId ?? Auth::id();

        return AuditLog::query()->create([
            'user_id' => $resolvedActorId !== null ? (int) $resolvedActorId : null,
            'action' => $action,
            'entity_type' => $target !== null ? $target->getMorphClass() : $entityType,
            'entity_id' => $target !== null ? (int) $target->getKey() : $entityId,
            'old_values' => $oldValues !== [] ? $oldValues : null,
            'new_values' => $newValues !== [] ? $newValues : null,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]);
    }
}
