<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Listeners;

use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Events\AdminUserCreated;
use App\Domains\Users\Events\AdminUserUpdated;

final class RecordAdminUserAuditLogs
{
    private const string ACTION_CREATED = 'admin.user_created';

    private const string ACTION_UPDATED = 'admin.user_updated';

    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handleCreated(AdminUserCreated $event): void
    {
        $this->auditLogService->log(
            self::ACTION_CREATED,
            $event->admin,
            $event->actorId,
            [],
            $event->attributes,
        );
    }

    public function handleUpdated(AdminUserUpdated $event): void
    {
        $this->auditLogService->log(
            self::ACTION_UPDATED,
            $event->admin,
            $event->actorId,
            $event->oldValues,
            $event->newValues,
        );
    }
}
