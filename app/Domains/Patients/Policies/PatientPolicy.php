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

        $therapistProfileId = (int) ($user->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return false;
        }

        return Patient::query()
            ->whereKey($patient->id)
            ->where('therapist_id', $therapistProfileId)
            ->exists();
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function update(User $user, Patient $patient): bool
    {
        return $this->view($user, $patient);
    }
}
