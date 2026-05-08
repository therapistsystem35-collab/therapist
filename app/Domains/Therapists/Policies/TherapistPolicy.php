<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Policies;

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

class TherapistPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, TherapistProfile $profile): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, TherapistProfile $profile): bool
    {
        return $user->isAdmin();
    }

    public function suspend(User $user, TherapistProfile $profile): bool
    {
        return $user->isAdmin();
    }
}
