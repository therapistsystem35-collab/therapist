<?php

declare(strict_types=1);

namespace App\Core\Audit\Services;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

final class AuditLogService
{
    public function log(
        string $action,
        ?Model $target = null,
        ?int $actorId = null,
        array $oldValues = [],
        array $newValues = [],
        ?string $entityType = null,
        ?int $entityId = null,
        // What kind of actor this was (spec 16.9.2). Trailing + nullable so every
        // existing caller is unchanged and their rows stay null, which reads as
        // "recorded before actor kinds existed" rather than as System.
        ?AuditActorType $actorType = null,
        // True stores a null user id even when someone is signed in. Public booking
        // events (patient, system) must not be attributed to a therapist or patient
        // who happens to be testing the link in the same browser (spec 21.1).
        bool $withoutActor = false,
    ): AuditLog {
        $resolvedActorId = $withoutActor ? null : $this->resolveActorId($actorId);

        return AuditLog::query()->create([
            'user_id' => $resolvedActorId,
            'actor_type' => $actorType,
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
