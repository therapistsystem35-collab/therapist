<?php

declare(strict_types=1);

namespace App\Domains\Users\Actions;

use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Models\User;

class UpdateAuthenticatedUserPasswordAction
{
    public function execute(User $user, UpdateAuthenticatedUserPasswordDTO $dto): User
    {
        $user->forceFill([
            'password' => $dto->password,
        ])->save();

        return $user->refresh();
    }
}
