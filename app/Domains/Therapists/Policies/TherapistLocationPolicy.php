<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Policies;

use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

final class TherapistLocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function view(User $user, TherapistLocation $location): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->owns($user, $location);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function update(User $user, TherapistLocation $location): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->owns($user, $location);
    }

    public function delete(User $user, TherapistLocation $location): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->owns($user, $location);
    }

    private function owns(User $user, TherapistLocation $location): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        $profileId = (int) ($user->therapistProfile?->id ?? 0);

        if ($profileId === 0) {
            return false;
        }

        return (int) $location->therapist_profile_id === $profileId;
    }
}
