<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Policies;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Users\Models\User;

class ExercisePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist() || $user->isAdmin();
    }

    public function view(User $user, Exercise $exercise): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return $this->isVisibleToPhysioTherapist($exercise, $user);
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist() || $user->isAdmin();
    }

    public function update(User $user, Exercise $exercise): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isPhysioTherapist()) {
            return false;
        }

        if ($exercise->is_default) {
            return false;
        }

        return $this->isOwnedByTherapist($exercise, $user);
    }

    public function delete(User $user, Exercise $exercise): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isPhysioTherapist()) {
            return false;
        }

        if ($exercise->is_default) {
            return false;
        }

        return $this->isOwnedByTherapist($exercise, $user);
    }

    private function isVisibleToPhysioTherapist(Exercise $exercise, User $user): bool
    {
        if ($exercise->is_default) {
            return (bool) $exercise->is_active;
        }

        return $this->isOwnedByTherapist($exercise, $user);
    }

    private function isOwnedByTherapist(Exercise $exercise, User $user): bool
    {
        return $exercise->user_id !== null && (int) $exercise->user_id === (int) $user->getKey();
    }
}
