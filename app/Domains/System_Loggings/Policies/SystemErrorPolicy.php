<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Policies;

use App\Domains\System_Loggings\Models\SystemError;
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
}
