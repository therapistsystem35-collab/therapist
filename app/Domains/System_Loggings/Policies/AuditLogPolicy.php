<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Policies;

use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, AuditLog $auditLog): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, AuditLog $auditLog): bool
    {
        return $user->isAdmin();
    }
}
