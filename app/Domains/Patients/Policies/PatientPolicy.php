<?php

declare(strict_types=1);

namespace App\Domains\Patients\Policies;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function view(User $user, Patient $patient): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        $therapistUserId = (int) auth()->id();

        if ($therapistUserId === 0) {
            return false;
        }

        return Patient::query()
            ->whereKey($patient->id)
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    /**
     * Link an existing system user to this therapist's caseload.
     * Same gate as create — exposed so Pages can authorize('link') explicitly.
     */
    public function link(User $user): bool
    {
        return $this->create($user);
    }

    public function update(User $user, Patient $patient): bool
    {
        return $this->view($user, $patient);
    }
}
