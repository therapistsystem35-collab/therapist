<?php

declare(strict_types=1);

namespace App\Core\Audit\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

final class AuditLogService
{
    /**
     * @param  AuditAction|string  $action  a case of AuditAction. A string is accepted only for code that cannot
     *                                      change (the frozen Leads page); it must still be an AuditAction value.
     */
    public function log(
        AuditAction|string $action,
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
        // Set for public events made by someone who is not signed in (a patient on a booking link). The
        // client IP is stored only as this function's hash of it, and no user agent is kept, so the audit
        // row holds no more about the visitor than the booking tables do. Every other caller stores the raw
        // IP and user agent as before.
        ?Closure $hashClientIp = null,
    ): AuditLog {
        $resolvedActorId = $withoutActor ? null : $this->resolveActorId($actorId);

        return AuditLog::query()->create([
            'user_id' => $resolvedActorId,
            'actor_type' => $actorType,
            'action' => $action instanceof AuditAction ? $action->value : $action,
            'entity_type' => $target !== null ? $target->getMorphClass() : $entityType,
            'entity_id' => $target !== null ? (int) $target->getKey() : $entityId,
            'old_values' => $oldValues !== [] ? $oldValues : null,
            'new_values' => $newValues !== [] ? $newValues : null,
            'ip_address' => $hashClientIp !== null ? (string) $hashClientIp(Request::ip()) : Request::ip(),
            'user_agent' => $hashClientIp !== null ? null : Request::userAgent(),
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
