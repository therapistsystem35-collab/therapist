<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Policies;

use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;

final class WorkoutSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function view(User $user, WorkoutSession $session): bool
    {
        return $this->owns($user, $session);
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function update(User $user, WorkoutSession $session): bool
    {
        return $this->owns($user, $session);
    }

    public function delete(User $user, WorkoutSession $session): bool
    {
        return $this->owns($user, $session);
    }

    private function owns(User $user, WorkoutSession $session): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return (int) $session->therapist_id === (int) $user->id;
    }
}
