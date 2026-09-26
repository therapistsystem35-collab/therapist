<?php

declare(strict_types=1);

namespace App\Domains\Patients\Policies;

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function view(User $user, Patient $patient): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isPhysioTherapist()) {
            return (int) ($patient->therapist_id ?? 0) === (int) $user->id;
        }

        if ($user->isPatient()) {
            if ((int) ($patient->user_id ?? 0) === (int) $user->id) {
                return true;
            }

            return GuardianPatient::query()
                ->active()
                ->where('guardian_user_id', $user->id)
                ->where('patient_id', $patient->id)
                ->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    /**
     * Link an existing system user to this therapist's caseload or admin practice.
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

    /**
     * Unlink a patient from a therapist relationship.
     */
    public function unlink(User $user, Patient $patient): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isPhysioTherapist()) {
            return (int) ($patient->therapist_id ?? 0) === (int) $user->id;
        }

        return false;
    }

    /**
     * Standard delete (soft delete or unlink).
     */
    public function delete(User $user, Patient $patient): bool
    {
        return $this->unlink($user, $patient);
    }

    /**
     * Permanent/hard delete across all relationships (Admin-only).
     */
    public function forceDelete(User $user, Patient $patient): bool
    {
        return $user->isAdmin();
    }

    /**
     * Manage care team / report access status.
     */
    public function updateReportsAccess(User $user, Patient $patient): bool
    {
        return $this->view($user, $patient);
    }
}
