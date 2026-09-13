<?php

declare(strict_types=1);

namespace App\Core\Audit\Policies;

use App\Core\Audit\Models\SystemError;
use App\Domains\Users\Models\User;

class SystemErrorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, SystemError $systemError): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, SystemError $systemError): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
