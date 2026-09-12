<?php

declare(strict_types=1);

namespace App\Domains\Users\Actions;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

final class AssignUserRoleAction
{
    /**
     * Safely updates the user's role bypassing the guarded $fillable attribute.
     */
    public function execute(User $user, UserRole $role): User
    {
        $user->forceFill(['role' => $role])->save();

        return $user;
    }
}
