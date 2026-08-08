<?php

declare(strict_types=1);

namespace App\Domains\Users\Policies;

use App\Domains\Users\Models\User;

class UserPolicy
{
    public function update(User $actor, User $target): bool
    {
        if ($actor->id !== $target->id) {
            return false;
        }

        return $actor->isAdmin();
    }

    public function updatePassword(User $actor, User $target): bool
    {
        if ($actor->id !== $target->id) {
            return false;
        }

        return $actor->isAdmin() || $actor->isPhysioTherapist();
    }

    public function updateProfile(User $actor, User $target): bool
    {
        if ($actor->id !== $target->id) {
            return false;
        }

        return $actor->isAdmin() || $actor->isPhysioTherapist();
    }
}
