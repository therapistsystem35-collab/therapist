<?php

declare(strict_types=1);

namespace App\Core\Audit\Listeners;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Users\Events\AdminUserCreated;
use App\Domains\Users\Events\AdminUserUpdated;

final class RecordAdminUserAuditLogs
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function handleCreated(AdminUserCreated $event): void
    {
        $this->auditLogService->log(
            AuditAction::AdminUserCreated,
            $event->admin,
            $event->actorId,
            [],
            $event->attributes,
        );
    }

    public function handleUpdated(AdminUserUpdated $event): void
    {
        $this->auditLogService->log(
            AuditAction::AdminUserUpdated,
            $event->admin,
            $event->actorId,
            $event->oldValues,
            $event->newValues,
        );
    }
}
