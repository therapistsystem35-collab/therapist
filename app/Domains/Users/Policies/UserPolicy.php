<?php

declare(strict_types=1);

namespace App\Domains\Users\Policies;

use App\Domains\Users\Models\User;

class UserPolicy
{
    public function updatePassword(User $actor, User $target): bool
    {
        return $actor->isAdmin() && $actor->id === $target->id;
    }
}
