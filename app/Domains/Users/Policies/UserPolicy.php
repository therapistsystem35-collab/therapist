<?php

declare(strict_types=1);

namespace App\Domains\Users\Policies;

use App\Domains\Users\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdmin();
    }

    public function create(User $actor): bool
    {
        return $actor->isAdmin();
    }

    public function update(User $actor, User $target): bool
    {
        if (! $actor->isAdmin()) {
            return false;
        }

        return $actor->id === $target->id || $target->isAdmin();
    }

    public function delete(User $actor, User $target): bool
    {
        return false;
    }

    public function updatePassword(User $actor, User $target): bool
    {
        if ($actor->id !== $target->id) {
            return false;
        }

        return $actor->isAdmin() || $actor->isPhysioTherapist() || $actor->isPatient();
    }

    public function updateProfile(User $actor, User $target): bool
    {
        if ($actor->id !== $target->id) {
            return false;
        }

        return $actor->isAdmin() || $actor->isPhysioTherapist() || $actor->isPatient();
    }
}
