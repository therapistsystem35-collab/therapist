<?php

declare(strict_types=1);

namespace App\Domains\Users\Services;

use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

/**
 * Small write helpers for guarded User attributes (role / password).
 */
final class UserService
{
    public function assignRole(User $user, UserRole $role): User
    {
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    public function updatePassword(User $user, UpdateAuthenticatedUserPasswordDTO $dto): User
    {
        $user->forceFill([
            'password' => $dto->password,
        ])->save();

        return $user->refresh();
    }
}
