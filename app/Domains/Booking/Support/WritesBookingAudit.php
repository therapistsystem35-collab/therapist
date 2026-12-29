<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Users\Models\User;

/**
 * Spec 21: every booking setup change is audited with actor_type therapist and
 * only the fields that changed.
 */
trait WritesBookingAudit
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    protected function audit(
        AuditLogService $audit,
        AuditAction $action,
        User $therapist,
        string $entityType,
        ?int $entityId,
        array $old,
        array $new,
    ): void {
        $audit->log(
            action: $action,
            actorId: $therapist->id,
            oldValues: $old,
            newValues: $new,
            entityType: $entityType,
            entityId: $entityId,
            actorType: AuditActorType::Therapist,
        );
    }
}
