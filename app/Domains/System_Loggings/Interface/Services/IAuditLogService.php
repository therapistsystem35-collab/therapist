<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Interface\Services;

use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

interface IAuditLogService
{
    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function log(
        string $action,
        ?Model $target = null,
        ?int $actorId = null,
        array $oldValues = [],
        array $newValues = [],
        ?string $entityType = null,
        ?int $entityId = null,
    ): AuditLog;
}
 