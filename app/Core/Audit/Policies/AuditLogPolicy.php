<?php

declare(strict_types=1);

namespace App\Core\Audit\Policies;

use App\Core\Audit\Models\AuditLog;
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
