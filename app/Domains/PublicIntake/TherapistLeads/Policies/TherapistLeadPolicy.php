<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Policies;

use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\Users\Models\User;

final class TherapistLeadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, TherapistLead $therapistLead): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, TherapistLead $therapistLead): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, TherapistLead $therapistLead): bool
    {
        return $user->isAdmin();
    }

    /** Bulk status and follow-up changes on a selection of leads. */
    public function updateAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Bulk delete of a selection of leads. */
    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
