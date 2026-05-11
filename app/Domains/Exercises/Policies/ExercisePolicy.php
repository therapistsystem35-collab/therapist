<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Policies;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Users\Models\User;

class ExercisePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function view(User $user, Exercise $exercise): bool
    {
        return $user->isPhysioTherapist();
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function update(User $user, Exercise $exercise): bool
    {
        return $user->isPhysioTherapist();
    }

    public function delete(User $user, Exercise $exercise): bool
    {
        return $user->isPhysioTherapist();
    }
}
