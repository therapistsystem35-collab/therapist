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
        return $user->isPhysioTherapist() || $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist() || $user->isAdmin();
    }

    public function update(User $user, Exercise $exercise): bool
    {
        return $user->isPhysioTherapist() || $user->isAdmin();
    }

    public function delete(User $user, Exercise $exercise): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }
}
