<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Policies;

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

final class TherapistProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function view(User $user, TherapistProfile $profile): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->ownsProfile($user, $profile);
    }

    public function update(User $user, TherapistProfile $profile): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->ownsProfile($user, $profile);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, TherapistProfile $profile): bool
    {
        return $user->isAdmin();
    }

    /**
     * Assign / extend subscription from Admin therapist detail.
     */
    public function assignPlan(User $user, TherapistProfile $profile): bool
    {
        return $user->isAdmin();
    }

    private function ownsProfile(User $user, TherapistProfile $profile): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return (int) $profile->user_id === (int) $user->id;
    }
}
