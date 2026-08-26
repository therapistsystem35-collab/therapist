<?php

declare(strict_types=1);

namespace App\Domains\Users\Actions;

use App\Domains\Users\DTO\UpdateAuthenticatedUserProfileDTO;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameCasing;

class UpdateAuthenticatedUserProfileAction
{
    public function execute(User $user, UpdateAuthenticatedUserProfileDTO $dto): User
    {
        $user->forceFill([
            'first_name' => NameCasing::format($dto->firstName) ?? $dto->firstName,
            'middle_name' => NameCasing::format($dto->middleName),
            'last_name' => NameCasing::format($dto->lastName) ?? $dto->lastName,
            'email' => $dto->email,
            'phone' => $dto->phone,
            'gender' => $dto->gender,
        ])->save();

        return $user->refresh();
    }
}
