<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Policies;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Users\Models\User;

final class InjuryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function view(User $user, Injury $injury): bool
    {
        return $this->owns($user, $injury);
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function update(User $user, Injury $injury): bool
    {
        return $this->owns($user, $injury);
    }

    public function delete(User $user, Injury $injury): bool
    {
        return $this->owns($user, $injury);
    }

    public function close(User $user, Injury $injury): bool
    {
        return $this->owns($user, $injury);
    }

    public function reopen(User $user, Injury $injury): bool
    {
        return $this->owns($user, $injury);
    }

    private function owns(User $user, Injury $injury): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return (int) $injury->therapist_id === (int) $user->id;
    }
}
